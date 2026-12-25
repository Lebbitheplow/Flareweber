<?php

namespace FlareWeber\Admin;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Route;
use MicroweberPackages\Product\Models\Product;

/**
 * Products for the admin SPA, backed by Microweber's Product model.
 * qty lives in content_data (`qty`, may be the string `nolimit`); price is
 * the `price` custom field written through CustomFieldPriceTrait.
 */
class ProductRepository
{
    public const LOW_STOCK_THRESHOLD = 3;

    public function __construct(
        private readonly ContentEditor $editor,
        private readonly ContentImages $images,
        private readonly ListingPages $listings
    ) {
    }

    public function count(): int
    {
        return $this->baseQuery()->count();
    }

    public function find(int $id): ?Product
    {
        return $this->baseQuery()->where('id', $id)->first();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function all(): array
    {
        $rows = $this->baseQuery()->orderByDesc('id')->get();
        $categories = $this->editor->categoryMap($rows->pluck('id')->map(fn ($id) => (int) $id)->all());

        return $rows
            ->map(fn (Product $product) => $this->present($product)
                + ['category_ids' => $categories[(int) $product->id] ?? []])
            ->values()
            ->all();
    }

    /**
     * Products whose quantity is tracked (numeric) and at or below the threshold.
     *
     * @return array<int, array{id: int, title: string, qty: int}>
     */
    public function lowStock(int $threshold = self::LOW_STOCK_THRESHOLD): array
    {
        $low = [];

        foreach ($this->baseQuery()->where('is_active', 1)->orderBy('id')->get(['id', 'title']) as $product) {
            $id = (int) $product->id;
            $set = $this->variants($product);
            $stock = $set->isEmpty() ? ['' => $this->normaliseQty($product->qty)] : [];
            foreach ($set->variants as $variant) {
                $stock[implode(' / ', $variant['options'])] = $variant['qty'];
            }
            foreach ($stock as $name => $qty) {
                if ($qty !== null && $qty <= $threshold) {
                    $low[] = [
                        'id' => $id,
                        'title' => (string) $product->title . ($name !== '' ? " ({$name})" : ''),
                        'qty' => $qty,
                    ];
                }
            }
        }

        return $low;
    }

    public function create(string $title, ?float $price = null): int
    {
        $product = new Product();
        $product->title = $title;
        $product->url = ContentEditor::slug('', $title);
        $product->content_body = ContentEditor::EMPTY_BODY;
        $product->is_active = 1;
        // Themes list products under the shop page, so that is their parent.
        $product->parent = $this->listings->findOrCreate('product');
        if ($price !== null) {
            $product->price = $price;
        }
        $product->save();

        return (int) $product->id;
    }

    /**
     * Save the given fields. Returns whether a redirect was added for a
     * changed address.
     *
     * @param array<string, mixed> $fields
     */
    public function patch(Product $product, array $fields): bool
    {
        $id = (int) $product->id;
        $variants = $this->variants($product);
        $data = [];

        // Validate the variants first: a bad option must not leave a half saved product.
        if (array_key_exists('options', $fields)) {
            $variants = $variants->withOptions((array) $fields['options']);
        }
        if (array_key_exists('variants', $fields)) {
            $variants = $variants->withVariants((array) $fields['variants']);
        }
        if (array_key_exists('options', $fields) || array_key_exists('variants', $fields)) {
            $data[VariantSet::FIELD] = $variants->encode();
        }
        if (array_key_exists('qty', $fields)) {
            $data['qty'] = $fields['qty'] === null ? 'nolimit' : (string) (int) $fields['qty'];
        }
        if (array_key_exists('sku', $fields)) {
            $data['sku'] = (string) ($fields['sku'] ?? '');
        }
        if (array_key_exists('requires_shipping', $fields)) {
            $data['fw_digital'] = $fields['requires_shipping'] ? '0' : '1';
        }

        $redirect = $this->editor->save($product, array_intersect_key($fields, array_flip([
            'title', 'slug', 'description', 'body', 'meta_title', 'meta_keywords', 'is_active', 'category_ids',
        ])));

        $product = $this->find($id) ?? $product;
        if (array_key_exists('price', $fields) || array_key_exists('compare_at_price', $fields)) {
            $current = ProductPricing::read($product);
            ProductPricing::write(
                $product,
                (float) ($fields['price'] ?? $current['price']),
                array_key_exists('compare_at_price', $fields) ? $fields['compare_at_price'] : $current['compare_at']
            );
            $product = $this->find($id) ?? $product;
        }

        // Always bump updated_at so "unpublished changes" sees qty/price edits
        // that only touch content_data / custom_fields.
        if ($data !== []) {
            $product->setContentData($data);
        }
        $product->updated_at = now();
        $product->save();

        return $redirect;
    }

    public function delete(int $id): void
    {
        \delete_content(['id' => $id]);
    }

    public function duplicate(int $id): Product
    {
        $source = $this->find($id);
        $copy = $this->find($this->editor->duplicate($id));
        $pricing = ProductPricing::read($source);
        ProductPricing::write($copy, $pricing['price'], $pricing['compare_at']);

        return $this->find((int) $copy->id);
    }

    /** @return array<string, mixed> */
    public function detail(Product $product): array
    {
        $variants = $this->variants($product);

        return $this->present($product) + $this->editor->detail($product) + [
            'requires_shipping' => $product->getContentDataByFieldName('fw_digital') !== '1',
            'images' => $this->images->list((int) $product->id),
            'options' => $variants->options,
            'variants' => $variants->present(),
        ];
    }

    public function variants(Product $product): VariantSet
    {
        return VariantSet::decode((int) $product->id, $product->getContentDataByFieldName(VariantSet::FIELD));
    }

    /**
     * @return array<string, mixed>
     */
    public function present(Product $product): array
    {
        $id = (int) $product->id;
        $sku = trim((string) $product->sku);
        $pricing = ProductPricing::read($product);
        $variants = $this->variants($product);
        $stock = array_column($variants->variants, 'qty');

        return [
            'id' => $id,
            'title' => (string) $product->title,
            'price' => $pricing['price'],
            'compare_at_price' => $pricing['compare_at'],
            'currency' => InstallSettings::currency(),
            // With variants, the total across them; one unlimited variant makes it unlimited.
            'qty' => $variants->isEmpty()
                ? $this->normaliseQty($product->qty)
                : (in_array(null, $stock, true) ? null : array_sum($stock)),
            'has_variants' => !$variants->isEmpty(),
            'sku' => $sku !== '' ? $sku : null,
            'image' => $this->image($id),
            'is_active' => (int) $product->is_active === 1,
            'url' => $this->link($id),
            'edit_url' => $this->editUrl($id),
            'updated_at' => $product->updated_at instanceof CarbonInterface
                ? $product->updated_at->toIso8601String()
                : null,
        ];
    }

    /**
     * Admin product editor: the `admin.product.edit` route registered by
     * MicroweberPackages\Product (resource `shop/product`), i.e.
     * /{admin}/shop/product/{id}/edit.
     */
    public function editUrl(int $id): string
    {
        if (Route::has('admin.product.edit')) {
            return route('admin.product.edit', $id);
        }

        return \admin_url('shop/product/' . $id . '/edit');
    }

    /**
     * Microweber stores `nolimit` (or nothing) for untracked stock; the API
     * exposes that as null.
     */
    public function normaliseQty(mixed $raw): ?int
    {
        if ($raw === null || $raw === '' || $raw === 'nolimit') {
            return null;
        }

        return is_numeric($raw) ? (int) $raw : null;
    }

    private function baseQuery(): Builder
    {
        return Product::query()
            ->where(fn (Builder $q) => $q->whereNull('is_deleted')->orWhere('is_deleted', 0));
    }

    private function link(int $id): ?string
    {
        try {
            $link = app()->content_manager->link($id);
        } catch (\Throwable) {
            return null;
        }

        return is_string($link) && $link !== '' ? $link : null;
    }

    private function image(int $id): ?string
    {
        try {
            $picture = app()->media_manager->get_picture($id, 'content');
        } catch (\Throwable) {
            return null;
        }

        if (!is_string($picture) || $picture === '') {
            return null;
        }

        return str_replace('{SITE_URL}', \site_url(), $picture);
    }
}
