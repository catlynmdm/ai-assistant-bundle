<?php

declare(strict_types=1);

namespace Catlyn\AiAssistantBundle\Tool;

use Catlyn\AiAssistantBundle\Exception\ValidationException;

final class SearchAssetsTool extends AbstractTool
{
    public function name(): string
    {
        return 'search_assets';
    }

    public function description(): string
    {
        return 'Finds assets (images, documents, videos) by file name, type or folder.';
    }

    public function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'query' => ['type' => 'string', 'description' => 'Part of the file name.'],
                'type' => ['type' => 'string', 'enum' => ['image', 'document', 'video', 'audio', 'text', 'archive', 'unknown']],
                'folder' => ['type' => 'string', 'description' => 'Folder path, for example /Products/Images.'],
                'limit' => ['type' => 'integer', 'description' => 'Default 20, at most 100.'],
            ],
        ];
    }

    protected function module(): string
    {
        return 'assets';
    }

    protected function operation(): string
    {
        return 'read';
    }

    public function run(array $input, ToolContext $context): ToolResult
    {
        if (!$context->catalog->canUseAssets($context->actor)) {
            throw new ValidationException('Your Catlyn rights do not include assets.');
        }
        $assets = $context->catalog->searchAssets(
            isset($input['query']) ? (string) $input['query'] : null,
            isset($input['type']) ? (string) $input['type'] : null,
            isset($input['folder']) ? (string) $input['folder'] : null,
            self::int($input, 'limit', 20, 1, 100),
            $context->actor,
        );

        return ToolResult::ok(
            ['returned' => \count($assets), 'items' => $assets],
            sprintf('Searched assets: %d found', \count($assets)),
            ['type' => 'assets', 'rows' => $assets],
        );
    }
}
