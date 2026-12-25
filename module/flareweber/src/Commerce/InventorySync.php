<?php

namespace FlareWeber\Commerce;

use FlareWeber\Admin\VariantSet;
use FlareWeber\Cloudflare\D1Database;
use FlareWeber\Models\Deployment;
use FlareWeber\Models\Site;
use FlareWeber\Support\Handoff;
use Illuminate\Support\Facades\DB;
use MicroweberPackages\Product\Models\Product;

/**
 * Copies stock from the live shop into Microweber. Edits made in Microweber
 * since the last publish are kept: the result is the live quantity plus
 * whatever was changed locally.
 */
class InventorySync
{
    /** @return array{updated: int, products: array<int, array{id: int, title: string, qty: int}>} */
    public function pull(Site $site): array
    {
        $db = new D1Database($site);
        $live = [];
        foreach ($db->query('SELECT variant_id, quantity, synced_quantity FROM inventory') as $row) {
            $live[(int) $row['variant_id']] = $row;
        }

        $changed = [];
        $synced = [];

        DB::transaction(function () use ($live, $db, &$changed, &$synced) {
            $products = Product::query()
                ->where(fn ($q) => $q->whereNull('is_deleted')->orWhere('is_deleted', 0))
                ->get();

            foreach ($products as $product) {
                $id = (int) $product->id;
                $set = VariantSet::decode($id, $product->getContentDataByFieldName(VariantSet::FIELD));
                $before = $set->isEmpty()
                    ? [$id * 10 => self::tracked($product->qty)]
                    : array_column($set->variants, 'qty', 'id');

                $after = [];
                foreach ($before as $variantId => $qty) {
                    $merged = self::merge($qty, $live[$variantId] ?? null);
                    if ($merged === null) {
                        continue;
                    }
                    $synced[] = $variantId;
                    if ($merged !== $qty) {
                        $after[$variantId] = $merged;
                    }
                }

                if ($after === []) {
                    continue;
                }

                // Written straight to content_data so updated_at stays put:
                // a stock pull is not an unpublished edit.
                $set->isEmpty()
                    ? $this->store($product, 'qty', (string) reset($after))
                    : $this->store($product, VariantSet::FIELD, $set->withQuantities($after)->encode());

                $changed[] = ['id' => $id, 'title' => (string) $product->title, 'qty' => array_sum(array_filter($after + $before))];
            }

            // Inside the transaction: if D1 can't be marked, the local change
            // is undone too, or the next pull would count it twice.
            foreach ($synced as $variantId) {
                if ((int) $live[$variantId]['quantity'] === (int) $live[$variantId]['synced_quantity']) {
                    continue;
                }
                $db->query(
                    'UPDATE inventory SET synced_quantity = ? WHERE variant_id = ?',
                    [(int) $live[$variantId]['quantity'], $variantId]
                );
            }
        });

        if ($changed !== [] && function_exists('cache_delete')) {
            \cache_delete('content_data');
            \cache_delete('content');
        }

        return ['updated' => count($changed), 'products' => $changed];
    }

    /** Bring sales into Microweber first, so the CMS and the live shop agree on stock. */
    public function pullBeforePublish(Site $site, Deployment $deployment): void
    {
        if (!$site->requiresEcommerce() || $site->published_at === null || !($site->settings['sync_inventory'] ?? true)) {
            return;
        }

        try {
            $updated = $this->pull($site)['updated'];
            if ($updated > 0) {
                $deployment->appendLog("Updated stock for {$updated} products from live sales.");
            }
        } catch (\Throwable $e) {
            // The seed merges stock as well, so sales are safe without this.
            $deployment->appendLog('Warning: could not copy live stock into Microweber: ' . Handoff::sanitize($e->getMessage(), 200));
        }
    }

    /**
     * @param array<string, mixed>|null $live
     * @return int|null merged stock, or null when there is nothing to merge
     */
    public static function merge(?int $local, ?array $live): ?int
    {
        if ($local === null || $live === null || !isset($live['synced_quantity'])) {
            return null;
        }

        $quantity = (int) $live['quantity'];
        $synced = (int) $live['synced_quantity'];

        // -1 means unlimited on either side.
        return $quantity < 0 || $synced < 0 ? null : max(0, $quantity + $local - $synced);
    }

    private static function tracked(mixed $qty): ?int
    {
        return is_numeric($qty) && (int) $qty >= 0 ? (int) $qty : null;
    }

    private function store(Product $product, string $field, string $value): void
    {
        DB::table('content_data')
            ->where('rel_type', $product->getMorphClass())
            ->where('rel_id', $product->id)
            ->where('field_name', $field)
            ->update(['field_value' => $value]);
    }
}
