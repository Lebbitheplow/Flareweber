<?php

namespace FlareWeber\Tests\Unit;

use FlareWeber\Compiler\SeedGenerator;
use PDO;
use PHPUnit\Framework\TestCase;

/** Runs the generated seed on SQLite with the Worker's real schema. D1 is SQLite with foreign keys on. */
class SeedDatabaseTest extends TestCase
{
    private PDO $db;

    protected function setUp(): void
    {
        $worker = dirname(__DIR__, 4) . '/worker';
        $this->db = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $this->db->exec('PRAGMA foreign_keys = ON');
        foreach ([$worker . '/schema.sql', ...glob($worker . '/migrations/*.sql')] as $file) {
            $this->db->exec((string) file_get_contents($file));
        }
    }

    private function publish(array $products, bool $syncInventory = true): void
    {
        $this->db->exec((new SeedGenerator())->generate($products, ['site_name' => "Bob's"], $syncInventory));
    }

    private function value(string $sql): mixed
    {
        return $this->db->query($sql)->fetchColumn();
    }

    private function product(array $overrides = []): array
    {
        return $overrides + [
            'id' => 1, 'title' => "Bob's Mug", 'slug' => 'mug', 'price_cents' => 1000, 'currency' => 'EUR',
            'quantity' => 10, 'categories' => [], 'images' => [],
        ];
    }

    public function testLinksCategoryParentsWhateverTheOrderAndIgnoresMissingOnes(): void
    {
        $this->publish([$this->product(['categories' => [
            ['id' => 2, 'name' => 'Mugs', 'slug' => 'mugs', 'parent_id' => 9],
            ['id' => 9, 'name' => 'Kitchen', 'slug' => 'kitchen'],
            ['id' => 4, 'name' => 'Gifts', 'slug' => 'gifts', 'parent_id' => 77],
        ]])]);

        $this->assertSame(9, $this->value('SELECT parent_id FROM categories WHERE id = 2'));
        $this->assertNull($this->value('SELECT parent_id FROM categories WHERE id = 4'));
    }

    public function testRepublishingKeepsWhatWasSoldInTheMeantime(): void
    {
        $this->publish([$this->product()]);
        $this->db->exec('UPDATE inventory SET quantity = quantity - 3');

        $this->publish([$this->product()]);
        $this->assertSame(7, $this->value('SELECT quantity FROM inventory'));

        // Five more arrived in the CMS: 7 left on the site plus 5.
        $this->publish([$this->product(['quantity' => 15])]);
        $this->assertSame(12, $this->value('SELECT quantity FROM inventory'));

        // Stock never goes below zero, and "unlimited" wins both ways.
        $this->publish([$this->product(['quantity' => 0])]);
        $this->assertSame(0, $this->value('SELECT quantity FROM inventory'));
        $this->publish([$this->product(['quantity' => -1])]);
        $this->assertSame(-1, $this->value('SELECT quantity FROM inventory'));
        $this->publish([$this->product(['quantity' => 4])]);
        $this->assertSame(4, $this->value('SELECT quantity FROM inventory'));
    }

    public function testStockIsUntouchedWhenSyncIsOff(): void
    {
        $this->publish([$this->product()]);
        $this->publish([$this->product(['quantity' => 50])], false);

        $this->assertSame(10, $this->value('SELECT quantity FROM inventory'));
    }

    public function testProductsCanSwapSlugs(): void
    {
        $this->publish([$this->product(), $this->product(['id' => 2, 'slug' => 'cup'])]);
        $this->publish([$this->product(['slug' => 'cup']), $this->product(['id' => 2, 'slug' => 'mug'])]);

        $this->assertSame('cup', $this->value('SELECT slug FROM products WHERE id = 1'));
        $this->assertSame('mug', $this->value('SELECT slug FROM products WHERE id = 2'));
    }

    public function testRemovedVariantsAndProductsAreHiddenNotDeleted(): void
    {
        $variants = [
            ['id' => 501, 'title' => 'Small', 'options' => ['Small'], 'price_cents' => 900, 'quantity' => 2],
            ['id' => 502, 'title' => 'Large', 'options' => ['Large'], 'price_cents' => 1500, 'quantity' => -1],
        ];
        $options = [['name' => 'Size', 'values' => ['Small', 'Large']]];

        $this->publish([$this->product(['options' => $options, 'variants' => $variants]), $this->product(['id' => 2, 'slug' => 'cup'])]);
        $this->assertSame('["Large"]', $this->value('SELECT options_json FROM product_variants WHERE id = 502'));

        $this->publish([$this->product(['options' => $options, 'variants' => [$variants[1]]])]);
        $this->assertSame(0, $this->value('SELECT is_active FROM product_variants WHERE id = 501'));
        $this->assertSame(1, $this->value('SELECT is_active FROM product_variants WHERE id = 502'));
        $this->assertSame(0, $this->value('SELECT is_active FROM products WHERE id = 2'));
        $this->assertSame(1, $this->value('SELECT is_active FROM products WHERE id = 1'));
    }
}
