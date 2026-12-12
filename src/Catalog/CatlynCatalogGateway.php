<?php

declare(strict_types=1);

namespace Catlyn\AiAssistantBundle\Catalog;

use Catlyn\AiAssistantBundle\Exception\ValidationException;
use Catlyn\AiAssistantBundle\Security\Actor;
use Catlyn\Model\Asset;
use Catlyn\Model\DataObject;
use Catlyn\Model\DataObject\ClassDefinition;
use Catlyn\Model\DataObject\ClassDefinition\Data;
use Catlyn\Model\DataObject\Concrete;
use Catlyn\Model\DataObject\QuantityValue\Unit;
use Catlyn\Model\Element\ElementInterface;
use Catlyn\Model\Element\Recyclebin\Item as RecyclebinItem;
use Catlyn\Model\Element\Service as ElementService;
use Catlyn\Model\User;
use Catlyn\Tool;
use Catlyn\Workflow\Manager as WorkflowManager;

/**
 * The real catalog, on top of Catlyn's data object and asset models.
 */
final class CatlynCatalogGateway implements CatalogGateway
{
    private const DEFAULT_FIELDS = 6;
    private const VERSION_NOTE = 'Changed by Catlyn AI Assistant';

    /** @var array<string, ClassInfo|null> */
    private array $cache = [];

    public function __construct(
        private readonly ConditionBuilder $conditions,
        private readonly ?WorkflowManager $workflows = null,
    ) {
    }

    public function classes(): array
    {
        $out = [];
        foreach ((new ClassDefinition\Listing())->load() as $definition) {
            $info = $this->classInfo((string) $definition->getName());
            if ($info) {
                $out[] = $info;
            }
        }

        return $out;
    }

    public function classInfo(string $name): ?ClassInfo
    {
        $key = strtolower($name);
        if (\array_key_exists($key, $this->cache)) {
            return $this->cache[$key];
        }
        $definition = ClassDefinition::getByName($name);
        if (!$definition) {
            foreach ((new ClassDefinition\Listing())->load() as $candidate) {
                if (strcasecmp((string) $candidate->getName(), $name) === 0) {
                    $definition = $candidate;
                    break;
                }
            }
        }
        if (!$definition) {
            return $this->cache[$key] = null;
        }

        $fields = [];
        foreach ($definition->getFieldDefinitions() as $fieldName => $def) {
            if ($def instanceof Data\Localizedfields) {
                foreach ($def->getFieldDefinitions() as $childName => $child) {
                    $fields[] = $this->field((string) $childName, $child, true);
                }
                continue;
            }
            $fields[] = $this->field((string) $fieldName, $def, false);
        }

        return $this->cache[$key] = new ClassInfo(
            (string) $definition->getId(),
            (string) $definition->getName(),
            (string) ($definition->getTitle() ?: $definition->getName()),
            $fields,
        );
    }

    public function languages(): array
    {
        $default = (string) Tool::getDefaultLanguage();
        $all = array_values(Tool::getValidLanguages());

        return $default !== '' ? array_values(array_unique([$default, ...$all])) : $all;
    }

    public function canUseObjects(Actor $actor): bool
    {
        return $this->user($actor)->isAllowed('objects');
    }

    public function canUseAssets(Actor $actor): bool
    {
        return $this->user($actor)->isAllowed('assets');
    }

    public function searchObjects(ClassInfo $class, array $filters, ?string $query, array $fields, int $limit, int $offset, ?string $sortBy, string $sortDir, ?string $locale, bool $includeUnpublished, Actor $actor): array
    {
        $listingClass = '\\Catlyn\\Model\\DataObject\\' . ucfirst($class->name) . '\\Listing';
        /** @var DataObject\Listing\Concrete $listing */
        $listing = new $listingClass();
        [$condition, $params] = $this->conditions->build($class, $filters, $query);
        if ($condition !== '') {
            $listing->setCondition($condition, $params);
        }
        if ($locale) {
            $listing->setLocale($locale);
        }
        $listing->setUnpublished($includeUnpublished);
        if ($sortBy) {
            $sortField = $this->conditions->resolve($class, $sortBy);
            $listing->setOrderKey($sortField->type === FieldInfo::QUANTITY ? $sortField->name . '__value' : $sortField->name);
            $listing->setOrder(strtolower($sortDir) === 'desc' ? 'desc' : 'asc');
        } else {
            $listing->setOrderKey('modificationDate');
            $listing->setOrder('desc');
        }

        $total = $listing->count();
        $listing->setLimit($limit);
        $listing->setOffset($offset);

        $user = $this->user($actor);
        $items = [];
        foreach ($listing->getObjects() as $object) {
            if ($object instanceof Concrete && $object->isAllowed('view', $user)) {
                $items[] = $this->export($object, $class, $fields !== [] ? $fields : $this->defaultFields($class), $locale, true);
            }
        }

        return ['total' => $total, 'items' => $items];
    }

    public function getObject(int $id, array $fields, ?string $locale, Actor $actor): ?array
    {
        $object = DataObject::getById($id);
        if (!$object instanceof Concrete || !$object->isAllowed('view', $this->user($actor))) {
            return null;
        }
        $class = $this->classInfo((string) $object->getClassName());

        return $class ? $this->export($object, $class, $fields !== [] ? $fields : array_map(static fn (FieldInfo $f) => $f->name, $class->fields), $locale, false) : null;
    }

    public function checkObject(int $id, string $permission, Actor $actor): array
    {
        $object = DataObject::getById($id);
        $user = $this->user($actor);
        if (!$object instanceof Concrete || !$object->isAllowed('view', $user)) {
            throw new ValidationException(sprintf('Object %d does not exist or you cannot see it.', $id));
        }
        $needed = [$permission];
        if ($permission === 'save' && $object->isPublished()) {
            $needed[] = 'publish';
        }
        foreach ($needed as $right) {
            if (!$object->isAllowed($right, $user)) {
                throw new ValidationException(sprintf('Your Catlyn rights do not allow "%s" on %s.', $right, $object->getFullPath()));
            }
        }
        if ($permission === 'delete' && $object->hasChildren()) {
            throw new ValidationException(sprintf('%s has child objects. Delete it in Catlyn yourself so you can see what goes with it.', $object->getFullPath()));
        }
        $class = $this->classInfo((string) $object->getClassName());

        return $this->export($object, $class ?? new ClassInfo('', (string) $object->getClassName(), '', []), array_map(static fn (FieldInfo $f) => $f->name, $class?->fields ?? []), null, false);
    }

    public function checkCreate(ClassInfo $class, string $folder, Actor $actor): ?string
    {
        $user = $this->user($actor);
        if (!$user->isAllowed('objects')) {
            return 'Your Catlyn rights do not include data objects.';
        }
        // The closest existing folder decides, the rest is created inside it.
        $path = '/' . trim($folder, '/');
        while (true) {
            if ($existing = DataObject::getByPath($path)) {
                return $existing->isAllowed('create', $user) ? null : sprintf('Your Catlyn rights do not allow creating objects in %s.', $existing->getFullPath());
            }
            if ($path === '/') {
                break;
            }
            $path = \dirname($path);
        }

        return 'The folder could not be found.';
    }

    public function createObject(ClassInfo $class, string $folder, string $key, array $values, bool $publish, ?string $locale, Actor $actor): array
    {
        if ($error = $this->checkCreate($class, $folder, $actor)) {
            throw new ValidationException($error);
        }
        $user = $this->user($actor);
        $className = '\\Catlyn\\Model\\DataObject\\' . ucfirst($class->name);
        /** @var Concrete $object */
        $object = new $className();
        $object->setParent(DataObject\Service::createFolderByPath('/' . trim($folder, '/')));
        $object->setKey(ElementService::getValidKey($key, 'object'));
        $object->setKey(DataObject\Service::getUniqueKey($object));
        $object->setUserOwner($actor->id);
        $object->setUserModification($actor->id);
        $object->setPublished($publish && $object->getParent()?->isAllowed('publish', $user));
        $this->assign($object, $class, $values, $locale);
        $this->save($object);

        return $this->export($object, $class, array_keys($values), $locale, false);
    }

    public function updateObject(int $id, array $values, ?bool $publish, ?string $locale, Actor $actor): array
    {
        $this->checkObject($id, 'save', $actor);
        $object = DataObject::getById($id, ['force' => true]);
        if (!$object instanceof Concrete) {
            throw new ValidationException(sprintf('Object %d no longer exists.', $id));
        }
        $class = $this->classInfo((string) $object->getClassName());
        if (!$class) {
            throw new ValidationException('The class of this object is not known.');
        }
        if ($publish !== null) {
            if (!$object->isAllowed('publish', $this->user($actor))) {
                throw new ValidationException('Your Catlyn rights do not allow publishing this object.');
            }
            $object->setPublished($publish);
        }
        $object->setUserModification($actor->id);
        $this->assign($object, $class, $values, $locale);
        $this->save($object);

        return $this->export($object, $class, array_keys($values), $locale, false);
    }

    public function deleteObject(int $id, Actor $actor): void
    {
        $this->checkObject($id, 'delete', $actor);
        $object = DataObject::getById($id, ['force' => true]);
        if ($object) {
            RecyclebinItem::create($object, $this->user($actor));
            $object->delete();
        }
    }

    public function searchAssets(?string $query, ?string $type, ?string $folder, int $limit, Actor $actor): array
    {
        $listing = new Asset\Listing();
        $where = ['`type` <> ?'];
        $params = ['folder'];
        if ($query = trim((string) $query)) {
            $where[] = '`filename` LIKE ?';
            $params[] = '%' . addcslashes($query, '%_\\') . '%';
        }
        if ($type = trim((string) $type)) {
            $where[] = '`type` = ?';
            $params[] = strtolower($type);
        }
        if ($folder = trim((string) $folder, " /")) {
            $where[] = '`path` LIKE ?';
            $params[] = '/' . addcslashes($folder, '%_\\') . '/%';
        }
        $listing->setCondition(implode(' AND ', $where), $params);
        $listing->setOrderKey('modificationDate');
        $listing->setOrder('desc');
        $listing->setLimit($limit);

        $user = $this->user($actor);
        $out = [];
        foreach ($listing->getAssets() as $asset) {
            if (!$asset->isAllowed('view', $user)) {
                continue;
            }
            $row = [
                'id' => $asset->getId(),
                'path' => $asset->getFullPath(),
                'type' => $asset->getType(),
                'mime' => $asset->getMimeType(),
                'size_kb' => (int) round(((int) $asset->getFileSize()) / 1024),
                'modified' => date('Y-m-d H:i', (int) $asset->getModificationDate()),
            ];
            if ($asset instanceof Asset\Image) {
                $row['width'] = $asset->getWidth();
                $row['height'] = $asset->getHeight();
            }
            $out[] = $row;
        }

        return $out;
    }

    public function workflowTransitions(int $id, Actor $actor): array
    {
        $object = $this->workflowSubject($id, $actor);
        $out = [];
        foreach ($this->workflows->getAllWorkflowsForSubject($object) as $workflow) {
            foreach ($workflow->getEnabledTransitions($object) as $transition) {
                $out[] = [
                    'workflow' => $workflow->getName(),
                    'transition' => $transition->getName(),
                    'label' => method_exists($transition, 'getLabel') ? (string) $transition->getLabel() : $transition->getName(),
                ];
            }
        }

        return $out;
    }

    public function applyTransition(int $id, string $workflow, string $transition, ?string $comment, Actor $actor): array
    {
        $object = $this->workflowSubject($id, $actor);
        foreach ($this->workflows->getAllWorkflowsForSubject($object) as $candidate) {
            if ($candidate->getName() !== $workflow) {
                continue;
            }
            if (!$candidate->can($object, $transition)) {
                throw new ValidationException(sprintf('Transition "%s" is not possible for this object right now.', $transition));
            }
            $this->workflows->applyWithAdditionalData($candidate, $object, $transition, ['notes' => (string) $comment], true);
            $class = $this->classInfo((string) $object->getClassName());

            return $this->export($object, $class ?? new ClassInfo('', '', '', []), [], null, false);
        }

        throw new ValidationException(sprintf('Workflow "%s" does not apply to this object.', $workflow));
    }

    private function workflowSubject(int $id, Actor $actor): Concrete
    {
        if (!$this->workflows) {
            throw new ValidationException('Workflows are not available in this Catlyn installation.');
        }
        $this->checkObject($id, 'save', $actor);
        $object = DataObject::getById($id, ['force' => true]);
        if (!$object instanceof Concrete) {
            throw new ValidationException(sprintf('Object %d no longer exists.', $id));
        }

        return $object;
    }

    private function user(Actor $actor): User
    {
        if (!$actor->user instanceof User) {
            throw new ValidationException('No Catlyn user is signed in.');
        }

        return $actor->user;
    }

    private function save(Concrete $object): void
    {
        try {
            $object->save(['versionNote' => self::VERSION_NOTE]);
        } catch (\Catlyn\Model\Element\ValidationException $e) {
            throw new ValidationException('Catlyn did not accept the values: ' . $e->getMessage());
        }
    }

    /** @param array<string, mixed> $values */
    private function assign(Concrete $object, ClassInfo $class, array $values, ?string $locale): void
    {
        foreach ($values as $name => $value) {
            $field = $class->field((string) $name);
            if (!$field || !$field->isWritable()) {
                throw new ValidationException(sprintf('Field "%s" cannot be set.', $name));
            }
            $value = match (true) {
                $value instanceof \DateTimeInterface => \Carbon\Carbon::instance(\DateTime::createFromInterface($value)),
                $field->type === FieldInfo::QUANTITY && \is_array($value) => $this->quantity($value),
                default => $value,
            };
            $setter = 'set' . ucfirst($field->name);
            $field->localized ? $object->$setter($value, $locale ?: Tool::getDefaultLanguage()) : $object->$setter($value);
        }
    }

    /** @param array{value: float, unit: string|null} $value */
    private function quantity(array $value): DataObject\Data\QuantityValue
    {
        $unit = $value['unit'] !== null ? Unit::getByAbbreviation($value['unit']) : null;

        return new DataObject\Data\QuantityValue($value['value'], $unit?->getId());
    }

    /** @return list<string> */
    private function defaultFields(ClassInfo $class): array
    {
        $names = [];
        if ($label = $class->labelField()) {
            $names[] = $label->name;
        }
        foreach ($class->fields as $field) {
            if (\count($names) >= self::DEFAULT_FIELDS) {
                break;
            }
            if (!\in_array($field->name, $names, true) && \in_array($field->type, [FieldInfo::TEXT, FieldInfo::NUMBER, FieldInfo::INTEGER, FieldInfo::SELECT, FieldInfo::QUANTITY, FieldInfo::BOOLEAN], true)) {
                $names[] = $field->name;
            }
        }

        return $names;
    }

    /**
     * @param list<string> $fields
     *
     * @return array<string, mixed>
     */
    private function export(Concrete $object, ClassInfo $class, array $fields, ?string $locale, bool $short): array
    {
        $values = [];
        foreach ($fields as $name) {
            $field = $class->field((string) $name);
            if (!$field) {
                continue;
            }
            $getter = 'get' . ucfirst($field->name);
            try {
                $raw = $field->localized ? $object->$getter($locale ?: Tool::getDefaultLanguage()) : $object->$getter();
            } catch (\Throwable) {
                continue;
            }
            $values[$field->name] = $this->plain($raw, $field, $short);
        }

        return [
            'id' => $object->getId(),
            'class' => $class->name,
            'key' => $object->getKey(),
            'path' => $object->getFullPath(),
            'published' => $object->isPublished(),
            'modified' => date('Y-m-d H:i', (int) $object->getModificationDate()),
            'values' => $values,
        ];
    }

    private function plain(mixed $raw, FieldInfo $field, bool $short): mixed
    {
        return match (true) {
            $raw === null, \is_scalar($raw) => \is_string($raw) && $short && mb_strlen($raw) > 300 ? mb_substr($raw, 0, 300) . '…' : $raw,
            $raw instanceof \DateTimeInterface => $raw->format($field->nativeType === 'datetime' ? 'Y-m-d H:i' : 'Y-m-d'),
            $raw instanceof DataObject\Data\QuantityValue => ['value' => $raw->getValue(), 'unit' => $raw->getUnit()?->getAbbreviation()],
            $raw instanceof Asset => $raw->getFullPath(),
            $raw instanceof DataObject\Data\Hotspotimage => $raw->getImage()?->getFullPath(),
            $raw instanceof DataObject\Data\ImageGallery => array_values(array_filter(array_map(static fn ($i) => $i?->getImage()?->getFullPath(), $raw->getItems() ?? []))),
            $raw instanceof ElementInterface => $raw->getType() . ' ' . $raw->getId() . ' ' . $raw->getFullPath(),
            \is_array($raw) => array_slice(array_map(fn ($v) => $this->plain($v, $field, true), $raw), 0, $short ? 10 : 50),
            $raw instanceof \Stringable => (string) $raw,
            default => null,
        };
    }

    private function field(string $name, Data $def, bool $localized): FieldInfo
    {
        $native = (string) $def->getFieldtype();
        $type = match ($native) {
            'input', 'email', 'firstname', 'lastname', 'urlSlug' => FieldInfo::TEXT,
            'textarea', 'wysiwyg' => FieldInfo::TEXTAREA,
            'numeric', 'slider' => $def instanceof Data\Numeric && $def->getInteger() ? FieldInfo::INTEGER : FieldInfo::NUMBER,
            'checkbox' => FieldInfo::BOOLEAN,
            'date', 'datetime' => FieldInfo::DATE,
            'select', 'country', 'language', 'gender' => FieldInfo::SELECT,
            'multiselect', 'countrymultiselect', 'languagemultiselect' => FieldInfo::MULTISELECT,
            'quantityValue' => FieldInfo::QUANTITY,
            'manyToOneRelation', 'manyToManyRelation', 'manyToManyObjectRelation', 'advancedManyToManyRelation', 'advancedManyToManyObjectRelation', 'reverseObjectRelation' => FieldInfo::RELATION,
            'image', 'imageGallery', 'hotspotimage', 'externalImage' => FieldInfo::IMAGE,
            default => FieldInfo::OTHER,
        };
        // A urlSlug is not a plain string, keep it read only.
        $readOnly = $native === 'urlSlug' || (method_exists($def, 'getNoteditable') && $def->getNoteditable());

        $options = [];
        if ($def instanceof Data\Select || $def instanceof Data\Multiselect) {
            foreach ((array) ($def->getOptions() ?? []) as $option) {
                if (\is_array($option) && ($option['value'] ?? '') !== '') {
                    $options[] = ['value' => (string) $option['value'], 'label' => (string) ($option['key'] ?? $option['value'])];
                }
            }
        }
        $units = [];
        if ($def instanceof Data\QuantityValue) {
            foreach ((array) ($def->getValidUnits() ?? []) as $unitId) {
                if ($unit = Unit::getById((string) $unitId)) {
                    $units[] = (string) $unit->getAbbreviation();
                }
            }
        }

        return new FieldInfo(
            $name,
            (string) ($def->getTitle() ?: $name),
            $type,
            (bool) $def->getMandatory(),
            $localized,
            $options,
            $units,
            $readOnly,
            $native,
        );
    }
}
