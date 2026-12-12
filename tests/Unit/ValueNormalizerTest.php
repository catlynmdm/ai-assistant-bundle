<?php

declare(strict_types=1);

namespace Catlyn\AiAssistantBundle\Tests\Unit;

use Catlyn\AiAssistantBundle\Catalog\FieldInfo;
use Catlyn\AiAssistantBundle\Catalog\ValueNormalizer;
use Catlyn\AiAssistantBundle\Exception\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ValueNormalizerTest extends TestCase
{
    private ValueNormalizer $n;

    protected function setUp(): void
    {
        $this->n = new ValueNormalizer();
    }

    public static function numbers(): iterable
    {
        yield ['1299.50', 1299.5];
        yield ['1.299,50', 1299.5];
        yield ['1,299.50', 1299.5];
        yield ['12,5', 12.5];
        yield [7, 7.0];
    }

    #[DataProvider('numbers')]
    public function testNumbers(mixed $in, float $out): void
    {
        self::assertSame($out, $this->n->normalize(new FieldInfo('price', 'Price', FieldInfo::NUMBER), $in));
    }

    public function testIntegerRejectsFractions(): void
    {
        $this->expectException(ValidationException::class);
        $this->n->normalize(new FieldInfo('stock', 'Stock', FieldInfo::INTEGER), '2.5');
    }

    public function testBooleanWords(): void
    {
        $f = new FieldInfo('active', 'Active', FieldInfo::BOOLEAN);
        self::assertTrue($this->n->normalize($f, 'haan'));
        self::assertFalse($this->n->normalize($f, 'nein'));
        self::assertTrue($this->n->normalize($f, 'Yes'));
    }

    public function testSelectMatchesLabelOrValue(): void
    {
        $f = new FieldInfo('color', 'Color', FieldInfo::SELECT, false, false, [['value' => 'red', 'label' => 'Red'], ['value' => 'navy', 'label' => 'Navy blue']]);
        self::assertSame('navy', $this->n->normalize($f, 'navy BLUE'));
        self::assertSame('red', $this->n->normalize($f, 'red'));
        $this->expectException(ValidationException::class);
        $this->n->normalize($f, 'green');
    }

    public function testQuantityChecksUnit(): void
    {
        $f = new FieldInfo('weight', 'Weight', FieldInfo::QUANTITY, false, false, [], ['g', 'kg']);
        self::assertEquals(['value' => 2.5, 'unit' => 'kg'], $this->n->normalize($f, ['value' => '2,5', 'unit' => 'kg']));
        $this->expectException(ValidationException::class);
        $this->n->normalize($f, ['value' => 3, 'unit' => 'lb']);
    }

    public function testDate(): void
    {
        $d = $this->n->normalize(new FieldInfo('launch', 'Launch', FieldInfo::DATE), '2027-01-15');
        self::assertInstanceOf(\DateTimeImmutable::class, $d);
        self::assertSame('2027-01-15', $d->format('Y-m-d'));
    }

    public function testMandatoryCannotBeEmptied(): void
    {
        $this->expectException(ValidationException::class);
        $this->n->normalize(new FieldInfo('name', 'Name', FieldInfo::TEXT, true), null);
    }

    public function testReadOnlyFieldIsRefused(): void
    {
        $this->expectException(ValidationException::class);
        $this->n->normalize(new FieldInfo('images', 'Images', FieldInfo::IMAGE), 'x.jpg');
    }
}
