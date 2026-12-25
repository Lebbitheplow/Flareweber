<?php

namespace FlareWeber\Admin;

use InvalidArgumentException;

/**
 * Product options and their variants, stored as JSON in the product's
 * `fw_variants` content data field. Variant ids are derived from the product
 * id and a counter that only moves forward, so an id seen by an order or a
 * cart is never given to a different variant later.
 */
final class VariantSet
{
    public const FIELD = 'fw_variants';

    public const MAX_OPTIONS = 3;

    public const MAX_VARIANTS = 100;

    private const ID_BASE = 1000000000;

    private const MAX_SEQUENCE = 999;

    /**
     * @param array<int, array{name: string, values: array<int, string>}> $options
     * @param array<int, array{id: int, options: array<int, string>, sku: string|null, price: float|null, qty: int|null}> $variants
     */
    private function __construct(
        private readonly int $productId,
        public readonly array $options,
        public readonly array $variants,
        private readonly int $next
    ) {
    }

    public static function decode(int $productId, mixed $raw): self
    {
        $data = is_string($raw) && $raw !== '' ? json_decode($raw, true) : $raw;
        $data = is_array($data) ? $data : [];

        $options = [];
        foreach ((array) ($data['options'] ?? []) as $option) {
            if (is_array($option) && isset($option['name'], $option['values'])) {
                $options[] = [
                    'name' => (string) $option['name'],
                    'values' => array_values(array_map('strval', (array) $option['values'])),
                ];
            }
        }

        $variants = [];
        $highest = 0;
        foreach ((array) ($data['variants'] ?? []) as $variant) {
            if (!is_array($variant) || (int) ($variant['id'] ?? 0) <= 0) {
                continue;
            }
            $highest = max($highest, (int) $variant['id'] - self::id($productId, 0));
            $variants[] = [
                'id' => (int) $variant['id'],
                'options' => array_values(array_map('strval', (array) ($variant['options'] ?? []))),
            ] + self::fields($variant);
        }

        // The counter must stay ahead of every id in use, even if it was lost.
        return new self($productId, $options, $variants, max((int) ($data['next'] ?? 1), $highest + 1));
    }

    public function isEmpty(): bool
    {
        return $this->variants === [];
    }

    /**
     * Replace the options. Combinations that still exist keep their id, SKU,
     * price and stock; new ones get a fresh id.
     *
     * @param array<int, mixed> $options
     */
    public function withOptions(array $options): self
    {
        $clean = self::cleanOptions($options);

        $combinations = $clean === [] ? [] : [[]];
        foreach ($clean as $option) {
            $expanded = [];
            foreach ($combinations as $combination) {
                foreach ($option['values'] as $value) {
                    $expanded[] = [...$combination, $value];
                }
            }
            $combinations = $expanded;

            if (count($combinations) > self::MAX_VARIANTS) {
                throw new InvalidArgumentException('Too many combinations. A product can have up to ' . self::MAX_VARIANTS . ' variants.');
            }
        }

        $existing = [];
        foreach ($this->variants as $variant) {
            $existing[self::key($variant['options'])] = $variant;
        }

        $next = $this->next;
        $variants = [];
        foreach ($combinations as $combination) {
            $kept = $existing[self::key($combination)] ?? null;
            if ($kept !== null) {
                $variants[] = $kept;

                continue;
            }

            if ($next > self::MAX_SEQUENCE) {
                throw new InvalidArgumentException('This product has used all of its variant ids. Duplicate it to keep adding variants.');
            }

            $variants[] = [
                'id' => self::id($this->productId, $next++),
                'options' => $combination,
                'sku' => null,
                'price' => null,
                'qty' => null,
            ];
        }

        return new self($this->productId, $clean, $variants, $next);
    }

    /**
     * Update SKU, price and stock, matching rows by their option values. Only
     * the keys present on a row are changed.
     *
     * @param array<int, mixed> $rows
     */
    public function withVariants(array $rows): self
    {
        $changes = [];
        foreach ($rows as $row) {
            if (is_array($row)) {
                $changes[self::key(array_map('strval', array_values((array) ($row['options'] ?? []))))] = $row;
            }
        }

        $variants = [];
        foreach ($this->variants as $variant) {
            $row = $changes[self::key($variant['options'])] ?? null;
            if ($row !== null) {
                $variant = array_merge($variant, array_intersect_key(self::fields($row), $row));
            }
            $variants[] = $variant;
        }

        return new self($this->productId, $this->options, $variants, $this->next);
    }

    /** @param array<int, int|null> $quantities variant id => quantity, null for unlimited */
    public function withQuantities(array $quantities): self
    {
        $variants = array_map(static function (array $variant) use ($quantities): array {
            if (array_key_exists($variant['id'], $quantities)) {
                $variant['qty'] = $quantities[$variant['id']];
            }

            return $variant;
        }, $this->variants);

        return new self($this->productId, $this->options, $variants, $this->next);
    }

    /** The same options and values for another product, with that product's ids. */
    public function copyTo(int $productId): self
    {
        return (new self($productId, [], [], 1))->withOptions($this->options)->withVariants($this->variants);
    }

    public function encode(): string
    {
        return (string) json_encode([
            'options' => $this->options,
            'variants' => $this->variants,
            'next' => $this->next,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /** @return array<int, array<string, mixed>> */
    public function present(): array
    {
        return array_map(
            static fn (array $variant) => ['id' => $variant['id'], 'title' => implode(' / ', $variant['options'])] + $variant,
            $this->variants
        );
    }

    public static function id(int $productId, int $sequence): int
    {
        return self::ID_BASE + $productId * 1000 + $sequence;
    }

    /**
     * @param array<string, mixed> $row
     * @return array{sku: string|null, price: float|null, qty: int|null}
     */
    private static function fields(array $row): array
    {
        $sku = trim((string) ($row['sku'] ?? ''));
        $price = $row['price'] ?? null;
        $qty = $row['qty'] ?? null;

        return [
            'sku' => $sku !== '' ? $sku : null,
            'price' => is_numeric($price) ? round(max(0.0, (float) $price), 2) : null,
            'qty' => is_numeric($qty) ? max(0, (int) $qty) : null,
        ];
    }

    /**
     * @param array<int, mixed> $options
     * @return array<int, array{name: string, values: array<int, string>}>
     */
    private static function cleanOptions(array $options): array
    {
        $clean = [];
        $names = [];

        foreach ($options as $option) {
            $name = trim((string) (is_array($option) ? ($option['name'] ?? '') : ''));
            $values = [];
            foreach (is_array($option) ? (array) ($option['values'] ?? []) : [] as $value) {
                $value = is_scalar($value) ? trim((string) $value) : '';
                if ($value !== '') {
                    $values[mb_strtolower($value)] ??= $value;
                }
            }

            if ($name === '' && $values === []) {
                continue;
            }
            if ($name === '' || $values === []) {
                throw new InvalidArgumentException('Every option needs a name and at least one value.');
            }
            if (isset($names[mb_strtolower($name)])) {
                throw new InvalidArgumentException("The option \"{$name}\" is listed twice.");
            }

            $names[mb_strtolower($name)] = true;
            $clean[] = ['name' => $name, 'values' => array_values($values)];
        }

        if (count($clean) > self::MAX_OPTIONS) {
            throw new InvalidArgumentException('A product can have up to ' . self::MAX_OPTIONS . ' options.');
        }

        return $clean;
    }

    /** @param array<int, string> $options */
    private static function key(array $options): string
    {
        return mb_strtolower((string) json_encode($options, JSON_UNESCAPED_UNICODE));
    }
}
