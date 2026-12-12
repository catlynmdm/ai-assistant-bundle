<?php

declare(strict_types=1);

namespace Catlyn\AiAssistantBundle\Command;

use Catlyn\AiAssistantBundle\Action\PendingActionRepository;
use Catlyn\AiAssistantBundle\Audit\AuditLog;
use Catlyn\AiAssistantBundle\Config\SettingsRepository;
use Catlyn\AiAssistantBundle\Export\ExportStore;
use Catlyn\AiAssistantBundle\Llm\ModelFactory;
use Catlyn\AiAssistantBundle\Security\SecretBox;
use Doctrine\DBAL\Connection;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'catlyn:ai-assistant:check', description: 'Shows whether the AI assistant is set up, and tidies old actions, downloads and log lines')]
final class CheckCommand extends Command
{
    public function __construct(
        private readonly Connection $db,
        private readonly SettingsRepository $settings,
        private readonly SecretBox $secrets,
        private readonly ModelFactory $models,
        private readonly PendingActionRepository $pending,
        private readonly ExportStore $exports,
        private readonly AuditLog $audit,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('ping', null, InputOption::VALUE_NONE, 'Send one short test message to the model')
            ->addOption('cleanup', null, InputOption::VALUE_NONE, 'Expire open actions, delete old downloads and finished actions')
            ->addOption('purge-log-days', null, InputOption::VALUE_REQUIRED, 'Also delete activity log lines older than this many days');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $ok = true;

        $missing = array_values(array_filter(
            ['catlyn_ai_config', 'catlyn_ai_audit', 'catlyn_ai_pending'],
            fn (string $t) => !$this->db->createSchemaManager()->tablesExist([$t]),
        ));
        if ($missing !== []) {
            $io->error('Missing tables: ' . implode(', ', $missing) . '. Run bin/console catlyn:bundle:install CatlynAiAssistantBundle.');

            return Command::FAILURE;
        }

        $settings = $this->settings->load();
        $key = $this->secrets->describe($settings->apiKey);
        $io->definitionList(
            ['Switched on' => $settings->enabled ? 'yes' : 'no'],
            ['Provider' => $settings->provider],
            ['Model' => $settings->model ?: '(none)'],
            ['API key' => !$key['set'] ? 'not saved' : ($key['source'] === 'env' ? $key['hint'] : 'saved, encrypted') . (!empty($key['broken']) ? ' (cannot be read)' : '')],
            ['Dedicated encryption key' => $this->secrets->hasDedicatedKey() ? 'yes' : 'no, using the app secret'],
        );
        if (!empty($key['broken'])) {
            $io->warning('The saved key cannot be decrypted. Was CATLYN_AI_ASSISTANT_KEY changed? Enter the key again under Setup.');
            $ok = false;
        }
        if (!$settings->isConfigured()) {
            $io->note('Not set up yet. An admin can add a model and key on the Setup tab.');
        }

        if ($input->getOption('ping') && $settings->isConfigured()) {
            try {
                $started = microtime(true);
                $model = $this->models->create($settings);
                $reply = $model->open('You check a connection. Reply with the single word OK.', [], [], 'Connection test')->send();
                $io->success(sprintf('%s answered "%s" in %d ms.', $model->label(), mb_substr(trim($reply->text), 0, 40), (int) round((microtime(true) - $started) * 1000)));
            } catch (\Throwable $e) {
                $io->error('The model did not answer: ' . $e->getMessage());
                $ok = false;
            }
        }

        if ($input->getOption('cleanup')) {
            $expired = $this->pending->expireAll();
            $purged = $this->pending->purge();
            $files = $this->exports->cleanup();
            $io->text(sprintf('Expired %d open actions, removed %d old actions and %d old downloads.', $expired, $purged, $files));
        }
        $days = $input->getOption('purge-log-days');
        if ($days !== null) {
            $days = max(1, (int) $days);
            $removed = $this->audit->purgeOlderThan(new \DateTimeImmutable('-' . $days . ' days'));
            $io->text(sprintf('Removed %d activity log lines older than %d days.', $removed, $days));
        }

        return $ok ? Command::SUCCESS : Command::FAILURE;
    }
}
