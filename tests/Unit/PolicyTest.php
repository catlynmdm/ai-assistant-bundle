<?php

declare(strict_types=1);

namespace Catlyn\AiAssistantBundle\Tests\Unit;

use Catlyn\AiAssistantBundle\Config\Policy;
use Catlyn\AiAssistantBundle\Config\Settings;
use Catlyn\AiAssistantBundle\Exception\ValidationException;
use PHPUnit\Framework\TestCase;

final class PolicyTest extends TestCase
{
    public function testDefaultsAreReadAndWriteWithoutDelete(): void
    {
        $p = Policy::defaults();
        self::assertTrue($p->allowsOperation('read'));
        self::assertTrue($p->allowsOperation('update'));
        self::assertFalse($p->allowsOperation('delete'));
        self::assertFalse($p->allowsModule('workflow'));
        self::assertTrue($p->allowsClass('Anything'));
    }

    public function testFromArrayKeepsOnlyKnownValues(): void
    {
        $p = Policy::fromArray([
            'modules' => ['objects' => true, 'assets' => false, 'hack' => true],
            'operations' => ['read' => true, 'create' => false, 'update' => false, 'delete' => false],
            'classMode' => 'only',
            'classes' => ['Product', ' ', 'Product'],
            'hiddenFields' => ['costPrice'],
            'reportFormats' => ['pdf', 'exe'],
            'maxBulk' => 5000,
        ]);
        self::assertFalse($p->allowsModule('assets'));
        self::assertFalse($p->allowsModule('hack'));
        self::assertSame(['Product'], $p->classes);
        self::assertTrue($p->allowsClass('product'));
        self::assertFalse($p->allowsClass('Category'));
        self::assertTrue($p->hidesField('COSTPRICE'));
        self::assertSame(['pdf'], $p->reportFormats);
        self::assertSame(200, $p->maxBulk);
    }

    public function testRoleRulesCanOnlyNarrow(): void
    {
        $p = Policy::fromArray([
            'operations' => ['read' => true, 'create' => true, 'update' => true, 'delete' => false],
            'roleRules' => [
                '3' => ['operations' => ['create' => false, 'delete' => true]],
                '4' => ['modules' => ['reports' => false]],
            ],
        ]);
        $editor = $p->forRoles([3]);
        self::assertFalse($editor->allowsOperation('create'));
        self::assertFalse($editor->allowsOperation('delete'), 'a role must not switch delete on');
        self::assertTrue($editor->allowsOperation('update'));
        self::assertFalse($p->forRoles([4])->allowsModule('reports'));
        self::assertTrue($p->forRoles([99])->allowsOperation('create'));
    }

    public function testOnlyModeNeedsAClass(): void
    {
        $this->expectException(ValidationException::class);
        Policy::fromArray(['classMode' => 'only', 'classes' => []])->validate();
    }

    public function testReportFormatNeedsReportsModule(): void
    {
        $p = Policy::fromArray(['modules' => ['reports' => false], 'reportFormats' => ['csv']]);
        self::assertFalse($p->allowsReportFormat('csv'));
    }

    public function testSettingsRoundTrip(): void
    {
        $s = Settings::fromArray(['enabled' => true, 'provider' => 'nonsense', 'effort' => 'extreme', 'model' => '']);
        self::assertSame('anthropic', $s->provider);
        self::assertSame('medium', $s->effort);
        self::assertSame('claude-opus-5-5', $s->model);
        self::assertFalse($s->isConfigured());
        self::assertTrue($s->with(['apiKey' => 'env:X'])->isConfigured());
        self::assertEquals($s->toArray(), Settings::fromArray($s->toArray())->toArray());
    }
}
