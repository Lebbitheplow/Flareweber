<?php

namespace FlareWeber\Stripe;

/** Discount codes: a Stripe coupon plus the promotion code shoppers type in. */
class DiscountService
{
    public function __construct(private readonly StripeApi $stripe)
    {
    }

    /** @return array<int, array<string, mixed>> */
    public function list(): array
    {
        $codes = [];
        $after = null;

        do {
            $page = $this->stripe->get('/promotion_codes', array_filter([
                'limit' => 100,
                'expand' => ['data.promotion.coupon'],
                'starting_after' => $after,
            ]));
            foreach ($page['data'] ?? [] as $code) {
                $codes[] = $this->present($code);
                $after = $code['id'];
            }
        } while (!empty($page['has_more']) && count($codes) < 1000);

        return $codes;
    }

    /** @param array<string, mixed> $data */
    public function create(array $data, string $currency): array
    {
        $currency = strtolower($currency);
        $coupon = $this->stripe->post('/coupons', array_filter([
            'name' => $data['code'],
            'duration' => 'once',
            'percent_off' => $data['percent_off'] ?? null,
            'amount_off' => isset($data['amount_off_cents']) ? StripeAmount::to((int) $data['amount_off_cents'], $currency) : null,
            'currency' => isset($data['amount_off_cents']) ? $currency : null,
        ], fn ($value) => $value !== null));

        $restrictions = isset($data['minimum_amount_cents'])
            ? ['minimum_amount' => StripeAmount::to((int) $data['minimum_amount_cents'], $currency), 'minimum_amount_currency' => $currency]
            : null;

        return $this->present($this->stripe->post('/promotion_codes', array_filter([
            'promotion' => ['type' => 'coupon', 'coupon' => $coupon['id']],
            'code' => $data['code'],
            'expires_at' => isset($data['expires_at']) ? strtotime((string) $data['expires_at']) : null,
            'max_redemptions' => $data['max_redemptions'] ?? null,
            'restrictions' => $restrictions,
            'expand' => ['promotion.coupon'],
        ], fn ($value) => $value !== null)));
    }

    public function setActive(string $id, bool $active): array
    {
        return $this->present($this->stripe->post('/promotion_codes/' . rawurlencode($id), [
            'active' => $active ? 'true' : 'false',
            'expand' => ['promotion.coupon'],
        ]));
    }

    /**
     * @param array<string, mixed> $code
     * @return array<string, mixed>
     */
    private function present(array $code): array
    {
        $coupon = is_array($code['promotion']['coupon'] ?? null) ? $code['promotion']['coupon'] : [];

        return [
            'id' => (string) $code['id'],
            'code' => (string) ($code['code'] ?? ''),
            'percent_off' => isset($coupon['percent_off']) ? (float) $coupon['percent_off'] : null,
            'amount_off_cents' => isset($coupon['amount_off'])
                ? StripeAmount::from((int) $coupon['amount_off'], (string) $coupon['currency'])
                : null,
            'currency' => isset($coupon['currency']) ? strtoupper((string) $coupon['currency']) : null,
            'active' => (bool) ($code['active'] ?? false),
            'expires_at' => isset($code['expires_at']) ? gmdate('c', (int) $code['expires_at']) : null,
            'max_redemptions' => isset($code['max_redemptions']) ? (int) $code['max_redemptions'] : null,
            'times_redeemed' => (int) ($code['times_redeemed'] ?? 0),
            'minimum_amount_cents' => isset($code['restrictions']['minimum_amount'])
                ? StripeAmount::from((int) $code['restrictions']['minimum_amount'], (string) $code['restrictions']['minimum_amount_currency'])
                : null,
        ];
    }
}
