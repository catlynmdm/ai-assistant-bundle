<?php

declare(strict_types=1);

namespace Catlyn\AiAssistantBundle\Tests\Support;

use Catlyn\AiAssistantBundle\Action\ActionExecutor;
use Catlyn\AiAssistantBundle\Action\PendingActionRepository;
use Catlyn\AiAssistantBundle\Agent\Assistant;
use Catlyn\AiAssistantBundle\Audit\AuditLog;
use Catlyn\AiAssistantBundle\Config\Settings;
use Catlyn\AiAssistantBundle\Config\SettingsRepository;
use Catlyn\AiAssistantBundle\Export\ExportStore;
use Catlyn\AiAssistantBundle\Export\ReportWriter;
use Catlyn\AiAssistantBundle\Llm\ChatModelInterface;
use Catlyn\AiAssistantBundle\Llm\ModelFactory;
use Catlyn\AiAssistantBundle\Security\Actor;
use Catlyn\AiAssistantBundle\Security\SecretBox;
use Catlyn\AiAssistantBundle\Tool;
use Doctrine\DBAL\Connection;
use Symfony\Component\HttpClient\MockHttpClient;

/** Wires the real services around a fake catalog and a scripted model. */
final class Fixtures
{
    public Connection $db;
    public FakeCatalog $catalog;
    public SettingsRepository $settings;
    public AuditLog $audit;
    public PendingActionRepository $pending;
    public Tool\ToolRegistry $tools;
    public ExportStore $exports;
    public ?ChatModelInterface $model = null;
    public string $exportDir;

    public function __construct(array $settings = [])
    {
        $this->db = Database::connection();
        $this->catalog = new FakeCatalog();
        $this->settings = new SettingsRepository($this->db);
        $this->audit = new AuditLog($this->db);
        $this->pending = new PendingActionRepository($this->db);
        $this->exportDir = sys_get_temp_dir() . '/cai-test-' . bin2hex(random_bytes(4));
        $this->exports = new ExportStore($this->exportDir);
        $this->tools = new Tool\ToolRegistry([
            new Tool\DescribeDataModelTool(),
            new Tool\SearchObjectsTool(),
            new Tool\GetObjectTool(),
            new Tool\SearchAssetsTool(),
            new Tool\CreateObjectTool(),
            new Tool\UpdateObjectsTool(),
            new Tool\DeleteObjectsTool(),
            new Tool\ListWorkflowTransitionsTool(),
            new Tool\WorkflowTransitionTool(),
            new Tool\ExportReportTool(new ReportWriter(), $this->exports),
        ]);
        $base = array_replace(['enabled' => true, 'apiKey' => 'env:TEST_KEY', 'model' => 'claude-opus-5-5'], $settings);
        $this->settings->save(Settings::fromArray($base), 1);
    }

    public function actor(int $id = 7, array $roles = []): Actor
    {
        return new Actor($id, 'Asha Mehta', false, $roles);
    }

    public function assistant(): Assistant
    {
        $fixtures = $this;
        $factory = new class(new SecretBox(null, 'test-secret'), new MockHttpClient(), $fixtures) extends ModelFactory {
            public function __construct(SecretBox $s, MockHttpClient $h, private readonly Fixtures $fixtures)
            {
                parent::__construct($s, $h);
            }

            public function create(Settings $settings): ChatModelInterface
            {
                return $this->fixtures->model ?? throw new \LogicException('No scripted model set.');
            }
        };

        return new Assistant($this->settings, $factory, $this->tools, $this->catalog, $this->pending, $this->audit);
    }

    public function executor(): ActionExecutor
    {
        return new ActionExecutor($this->pending, $this->settings, $this->tools, $this->catalog, $this->audit);
    }

    /** @return list<array<string, mixed>> */
    public function auditRows(?string $kind = null): array
    {
        return $this->audit->list($kind ? ['kind' => $kind] : [], 200)['items'];
    }
}
