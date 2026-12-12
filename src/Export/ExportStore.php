<?php

declare(strict_types=1);

namespace Catlyn\AiAssistantBundle\Export;

/**
 * Keeps generated reports for a day. A file can only be fetched by the user who made it.
 */
class ExportStore
{
    private const TTL = 86400;

    public function __construct(private readonly string $directory)
    {
    }

    public function save(int $userId, string $filename, string $mime, string $content): string
    {
        $this->cleanup();
        if (!is_dir($this->directory) && !mkdir($this->directory, 0770, true) && !is_dir($this->directory)) {
            throw new \RuntimeException('Cannot create the export folder.');
        }
        $token = bin2hex(random_bytes(16));
        file_put_contents($this->path($token, 'bin'), $content);
        file_put_contents($this->path($token, 'json'), json_encode([
            'user' => $userId,
            'filename' => $filename,
            'mime' => $mime,
            'created' => time(),
        ]));

        return $token;
    }

    /** @return array{path: string, filename: string, mime: string}|null */
    public function open(string $token, int $userId): ?array
    {
        if (!preg_match('/^[a-f0-9]{32}$/', $token) || !is_file($this->path($token, 'json'))) {
            return null;
        }
        $meta = json_decode((string) file_get_contents($this->path($token, 'json')), true);
        if (!\is_array($meta) || (int) ($meta['user'] ?? 0) !== $userId || time() - (int) ($meta['created'] ?? 0) > self::TTL) {
            return null;
        }

        return ['path' => $this->path($token, 'bin'), 'filename' => (string) $meta['filename'], 'mime' => (string) $meta['mime']];
    }

    public function cleanup(): int
    {
        $removed = 0;
        foreach (glob($this->directory . '/*.json') ?: [] as $file) {
            if (filemtime($file) < time() - self::TTL) {
                @unlink($file);
                @unlink(substr($file, 0, -5) . '.bin');
                ++$removed;
            }
        }

        return $removed;
    }

    private function path(string $token, string $ext): string
    {
        return rtrim($this->directory, '/') . '/' . $token . '.' . $ext;
    }
}
