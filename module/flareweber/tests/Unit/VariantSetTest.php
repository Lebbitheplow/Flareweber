<?php

namespace FlareWeber\Tests\Unit;

use FlareWeber\Admin\VariantSet;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class VariantSetTest extends TestCase
{
    private const SIZES = ['name' => 'Size', 'values' => ['S', 'M']];

    private function shirt(): VariantSet
    {
        return VariantSet::decode(7, null)
            ->withOptions([self::SIZES, ['name' => 'Color', 'values' => ['Red', 'Blue']]])
            ->withVariants([['options' => ['S', 'Blue'], 'sku' => ' S-B ', 'price' => '12.5', 'qty' => '4']]);
    }

    public function testBuildsEveryCombinationWithStableIds(): void
    {
        $set = $this->shirt();

        $this->assertSame([['S', 'Red'], ['S', 'Blue'], ['M', 'Red'], ['M', 'Blue']], array_column($set->variants, 'options'));
        $this->assertSame([1000007001, 1000007002, 1000007003, 1000007004], array_column($set->variants, 'id'));
        $this->assertSame(['id' => 1000007002, 'options' => ['S', 'Blue'], 'sku' => 'S-B', 'price' => 12.5, 'qty' => 4], $set->variants[1]);
        $this->assertSame('S / Blue', $set->present()[1]['title']);
    }

    public function testKeptCombinationsKeepTheirDataAndRemovedIdsAreNeverReused(): void
    {
        $set = VariantSet::decode(7, $this->shirt()->encode())
            ->withOptions([self::SIZES, ['name' => 'Color', 'values' => ['Blue']]])
            ->withOptions([self::SIZES, ['name' => 'Color', 'values' => ['Blue', 'Red']]]);

        $byName = array_column($set->present(), null, 'title');
        $this->assertSame(1000007002, $byName['S / Blue']['id']);
        $this->assertSame('S-B', $byName['S / Blue']['sku']);
        $this->assertSame(1000007005, $byName['S / Red']['id']);
    }

    public function testRowsOnlyChangeTheKeysTheyCarry(): void
    {
        $set = $this->shirt()->withVariants([['options' => ['S', 'Blue'], 'qty' => null]]);

        $this->assertNull($set->variants[1]['qty']);
        $this->assertSame(12.5, $set->variants[1]['price']);
    }

    public function testCopyGetsItsOwnIds(): void
    {
        $copy = $this->shirt()->copyTo(8);

        $this->assertSame(1000008002, $copy->variants[1]['id']);
        $this->assertSame('S-B', $copy->variants[1]['sku']);
    }

    public function testNoOptionsMeansNoVariants(): void
    {
        $this->assertTrue($this->shirt()->withOptions([])->isEmpty());
        $this->assertTrue(VariantSet::decode(7, '{broken')->isEmpty());
    }

    public function testRejectsTooManyCombinations(): void
    {
        $this->expectException(InvalidArgumentException::class);
        VariantSet::decode(7, null)->withOptions([
            ['name' => 'A', 'values' => range(1, 11)], ['name' => 'B', 'values' => range(1, 10)],
        ]);
    }

    public function testRejectsDuplicateOptionNames(): void
    {
        $this->expectException(InvalidArgumentException::class);
        VariantSet::decode(7, null)->withOptions([self::SIZES, ['name' => 'size', 'values' => ['L']]]);
    }
}
