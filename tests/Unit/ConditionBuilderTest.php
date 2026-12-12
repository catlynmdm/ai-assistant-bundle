<?php

declare(strict_types=1);

namespace Catlyn\AiAssistantBundle\Tests\Unit;

use Catlyn\AiAssistantBundle\Catalog\ConditionBuilder;
use Catlyn\AiAssistantBundle\Catalog\FieldInfo;
use Catlyn\AiAssistantBundle\Exception\ValidationException;
use Catlyn\AiAssistantBundle\Tests\Support\FakeCatalog;
use PHPUnit\Framework\TestCase;

final class ConditionBuilderTest extends TestCase
{
    public function testGtinEquals(): void
    {
        [$sql, $params] = (new ConditionBuilder())->build((new FakeCatalog())->product(), [['field' => 'gtin', 'op' => 'eq', 'value' => '444555']]);
        self::assertSame('`gtin` = ?', $sql);
        self::assertSame(['444555'], $params);
    }

    public function testLikeIsEscapedAndQuantityUsesValueColumn(): void
    {
        [$sql, $params] = (new ConditionBuilder())->build((new FakeCatalog())->product(), [
            ['field' => 'name', 'op' => 'contains', 'value' => '50%_off'],
            ['field' => 'weight', 'op' => 'gt', 'value' => '1,5'],
        ]);
        self::assertSame('`name` LIKE ? AND `weight__value` > ?', $sql);
        self::assertSame(['%50\%\_off%', 1.5], $params);
    }

    public function testFreeTextSearchesKeyAndTextFields(): void
    {
        [$sql, $params] = (new ConditionBuilder())->build((new FakeCatalog())->product(), [], 'runner');
        self::assertStringContainsString('`key` LIKE ?', $sql);
        self::assertStringContainsString('`gtin` LIKE ?', $sql);
        self::assertContains('%runner%', $params);
    }

    public function testHiddenFieldCannotBeFiltered(): void
    {
        $this->expectException(ValidationException::class);
        (new ConditionBuilder())->build((new FakeCatalog())->product(), [['field' => 'costPrice', 'op' => 'lt', 'value' => 10]], null, static fn (string $f) => $f === 'costPrice');
    }

    public function testUnknownFieldAndOperator(): void
    {
        $b = new ConditionBuilder();
        $class = (new FakeCatalog())->product();
        try {
            $b->build($class, [['field' => 'name; DROP TABLE x', 'value' => 1]]);
            self::fail('expected an error');
        } catch (ValidationException) {
        }
        $this->expectException(ValidationException::class);
        $b->build($class, [['field' => 'name', 'op' => 'regexp', 'value' => '.*']]);
    }

    public function testColumnNamesAreChecked(): void
    {
        self::assertSame('`price`', ConditionBuilder::column('price'));
        $this->expectException(ValidationException::class);
        ConditionBuilder::column('price`; --');
    }

    public function testSystemFields(): void
    {
        [$sql] = (new ConditionBuilder())->build((new FakeCatalog())->product(), [['field' => 'published', 'op' => 'eq', 'value' => 'no']]);
        self::assertSame('`published` = ?', $sql);
        self::assertSame(FieldInfo::BOOLEAN, (new ConditionBuilder())->resolve((new FakeCatalog())->product(), 'published')->type);
    }
}
