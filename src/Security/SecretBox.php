<?php

declare(strict_types=1);

namespace Catlyn\AiAssistantBundle\Security;

use Catlyn\AiAssistantBundle\Exception\ConfigurationException;

/**
 * Seals and opens the stored model API key.
 *
 * Values are kept as "enc:v1:<base64>" (sodium secretbox) or as "env:NAME" references,
 * so the plain key never lands in the database.
 */
final class SecretBox
{
    private const PREFIX = 'enc:v1:';
    private const ENV_PREFIX = 'env:';

    private readonly string $key;
    private readonly bool $dedicatedKey;

    public function __construct(?string $encryptionKey, string $fallbackSecret)
    {
        $encryptionKey = trim((string) $encryptionKey);
        if ($encryptionKey !== '') {
            $raw = base64_decode($encryptionKey, true);
            if ($raw === false || \strlen($raw) !== SODIUM_CRYPTO_SECRETBOX_KEYBYTES) {
                throw new ConfigurationException('CATLYN_AI_ASSISTANT_KEY must be a base64 encoded 32 byte key. Generate one with: php -r "echo base64_encode(random_bytes(32));"');
            }
            $this->key = $raw;
            $this->dedicatedKey = true;
        } else {
            // Falls back to the app secret so a fresh install works; health check nudges towards a dedicated key.
            $this->key = sodium_crypto_generichash('catlyn-ai-assistant|' . $fallbackSecret, '', SODIUM_CRYPTO_SECRETBOX_KEYBYTES);
            $this->dedicatedKey = false;
        }
    }

    public function hasDedicatedKey(): bool
    {
        return $this->dedicatedKey;
    }

    public function seal(string $plain): string
    {
        if ($plain === '' || self::isEnvReference($plain)) {
            return $plain;
        }
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);

        return self::PREFIX . base64_encode($nonce . sodium_crypto_secretbox($plain, $nonce, $this->key));
    }

    /** Returns the usable secret, resolving env references at call time. */
    public function open(string $stored): string
    {
        if ($stored === '') {
            return '';
        }
        if (self::isEnvReference($stored)) {
            $name = substr($stored, \strlen(self::ENV_PREFIX));
            $value = $_ENV[$name] ?? $_SERVER[$name] ?? getenv($name);
            if ($value === false || $value === null || $value === '') {
                throw new ConfigurationException(sprintf('Environment variable %s is referenced for the API key but is not set on this server.', $name));
            }

            return (string) $value;
        }
        if (!str_starts_with($stored, self::PREFIX)) {
            throw new ConfigurationException('A stored credential is in an unknown format. Enter it again in Setup.');
        }
        $raw = base64_decode(substr($stored, \strlen(self::PREFIX)), true);
        if ($raw === false || \strlen($raw) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) {
            throw new ConfigurationException('A stored credential is damaged. Enter it again in Setup.');
        }
        $plain = sodium_crypto_secretbox_open(
            substr($raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES),
            substr($raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES),
            $this->key
        );
        if ($plain === false) {
            throw new ConfigurationException('A stored credential could not be decrypted. The encryption key (CATLYN_AI_ASSISTANT_KEY or APP_SECRET) has probably changed. Enter the API key again.');
        }

        return $plain;
    }

    /** Safe description for the UI: never contains the secret itself. */
    public function describe(string $stored): array
    {
        if ($stored === '') {
            return ['set' => false];
        }
        if (self::isEnvReference($stored)) {
            return ['set' => true, 'source' => 'env', 'hint' => $stored];
        }
        try {
            $plain = $this->open($stored);
            $hint = \strlen($plain) > 12 ? '•••• ' . substr($plain, -4) : '••••';
        } catch (ConfigurationException) {
            return ['set' => true, 'source' => 'encrypted', 'hint' => 'Cannot be read, enter it again', 'broken' => true];
        }

        return ['set' => true, 'source' => 'encrypted', 'hint' => $hint];
    }

    public static function isEnvReference(string $value): bool
    {
        return (bool) preg_match('/^env:[A-Za-z_][A-Za-z0-9_]*$/', $value);
    }
}
