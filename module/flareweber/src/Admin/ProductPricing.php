<?php

namespace FlareWeber\Admin;

use Illuminate\Support\Facades\DB;
use MicroweberPackages\Offer\Models\Offer;

/**
 * The price a shopper pays and the struck-through price next to it.
 *
 * Microweber keeps the regular price in the `price` custom field and a sale
 * price in the offers table, and its themes print the sale price while an
 * offer is active. Reading both here keeps the price charged at checkout equal
 * to the price printed on the page.
 */
class ProductPricing
{
    /** @return array{price: float, compare_at: float|null} */
    public static function read(object $product): array
    {
        $regular = self::number($product->price ?? 0);
        $offer = self::activeOffer((int) $product->id);

        if ($offer !== null && $offer > 0) {
            return ['price' => $offer, 'compare_at' => $regular > $offer ? $regular : null];
        }

        return ['price' => $regular, 'compare_at' => null];
    }

    /** Store a price and an optional higher compare-at price. The product must already be saved. */
    public static function write(object $product, float $price, ?float $compareAt): void
    {
        $onSale = $compareAt !== null && $compareAt > $price;

        $product->price = $onSale ? $compareAt : $price;
        $product->setContentData([
            'has_special_price' => $onSale ? 1 : 0,
            'special_price' => $onSale ? (string) $price : '',
        ]);
        $product->save();

        $priceId = DB::table('custom_fields')
            ->where('rel_type', $product->getMorphClass())
            ->where('rel_id', $product->id)
            ->where('type', 'price')
            ->orderBy('id')
            ->value('id');

        if ($priceId === null) {
            return;
        }

        $existing = DB::table('offers')->where('product_id', $product->id)->where('price_id', $priceId)->value('id');
        if ($existing === null && !$onSale) {
            return;
        }

        // Offer::add parses the amount with the shop's own number format, so
        // write the row directly and clear the same cache it clears.
        $values = [
            'product_id' => (int) $product->id,
            'price_id' => (int) $priceId,
            'is_active' => $onSale ? 1 : 0,
            'expires_at' => null,
            'updated_at' => now(),
        ];
        if ($onSale) {
            $values['offer_price'] = $price;
        }

        if ($existing !== null) {
            Offer::query()->whereKey($existing)->update($values);
        } else {
            Offer::query()->create($values);
        }

        if (function_exists('cache_delete')) {
            \cache_delete('offers');
        }
    }

    public static function number(mixed $value): float
    {
        if (is_string($value)) {
            $value = str_replace(',', '.', trim($value));
        }

        return is_numeric($value) ? (float) $value : 0.0;
    }

    private static function activeOffer(int $productId): ?float
    {
        try {
            $price = DB::table('offers')
                ->join('custom_fields', 'offers.price_id', '=', 'custom_fields.id')
                ->where('custom_fields.type', 'price')
                ->where('offers.product_id', $productId)
                ->where('offers.is_active', 1)
                ->where(fn ($q) => $q->whereNull('offers.expires_at')->orWhere('offers.expires_at', '>', now()))
                ->orderByDesc('offers.id')
                ->value('offers.offer_price');
        } catch (\Throwable) {
            return null; // the offers module is optional
        }

        return $price === null ? null : (float) $price;
    }
}
