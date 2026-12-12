<?php

declare(strict_types=1);

namespace Catlyn\AiAssistantBundle\Tests\Unit;

use Catlyn\AiAssistantBundle\Exception\ConfigurationException;
use Catlyn\AiAssistantBundle\Security\SecretBox;
use PHPUnit\Framework\TestCase;

final class SecretBoxTest extends TestCase
{
    public function testSealAndOpen(): void
    {
        $box = new SecretBox(base64_encode(random_bytes(32)), 'app');
        $sealed = $box->seal('sk-ant-test-1234567890');
        self::assertStringStartsWith('enc:v1:', $sealed);
        self::assertStringNotContainsString('1234567890', $sealed);
        self::assertSame('sk-ant-test-1234567890', $box->open($sealed));
        self::assertSame('•••• 7890', $box->describe($sealed)['hint']);
        self::assertTrue($box->hasDedicatedKey());
    }

    public function testOtherKeyCannotOpen(): void
    {
        $sealed = (new SecretBox(null, 'one'))->seal('secret-value-123456');
        $other = new SecretBox(null, 'two');
        self::assertTrue($other->describe($sealed)['broken']);
        $this->expectException(ConfigurationException::class);
        $other->open($sealed);
    }

    public function testEnvReference(): void
    {
        $box = new SecretBox(null, 'app');
        $_ENV['CAI_TEST_KEY'] = 'from-env';
        self::assertSame('env:CAI_TEST_KEY', $box->seal('env:CAI_TEST_KEY'));
        self::assertSame('from-env', $box->open('env:CAI_TEST_KEY'));
        unset($_ENV['CAI_TEST_KEY']);
        $this->expectException(ConfigurationException::class);
        $box->open('env:CAI_TEST_MISSING_KEY');
    }

    public function testBadDedicatedKeyIsRejected(): void
    {
        $this->expectException(ConfigurationException::class);
        new SecretBox('too-short', 'app');
    }
}
