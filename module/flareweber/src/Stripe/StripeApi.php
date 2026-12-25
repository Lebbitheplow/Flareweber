<?php

namespace FlareWeber\Stripe;

use FlareWeber\Models\Site;
use Illuminate\Support\Facades\Http;

/** Calls to Stripe with a site's own key, pinned to one API version. */
class StripeApi
{
    /** Keep equal to STRIPE_API_VERSION in worker/src/lib/stripe.ts. */
    public const VERSION = '2026-12-16.endive';

    private function __construct(private readonly string $key)
    {
    }

    public static function forSite(Site $site): ?self
    {
        $key = (string) $site->secret('stripe_secret_key');

        return $key !== '' ? new self($key) : null;
    }

    public static function base(): string
    {
        return rtrim((string) config('flareweber.stripe.api_base', 'https://api.stripe.com/v1'), '/');
    }

    /** @return array<string, mixed> */
    public function get(string $path, array $query = []): array
    {
        return $this->send('get', $path, $query);
    }

    /** @return array<string, mixed> */
    public function post(string $path, array $params, ?string $idempotencyKey = null): array
    {
        return $this->send('post', $path, $params, $idempotencyKey);
    }

    /** @return array<string, mixed> */
    private function send(string $method, string $path, array $params, ?string $idempotencyKey = null): array
    {
        $request = Http::asForm()->withToken($this->key)->timeout(20)->withHeaders(array_filter([
            'Stripe-Version' => self::VERSION,
            'Idempotency-Key' => $idempotencyKey,
        ]));
        $response = $request->{$method}(self::base() . $path, $params);

        if (!$response->successful()) {
            throw new StripeApiException(
                (string) ($response->json('error.message') ?? 'Stripe answered HTTP ' . $response->status() . '.'),
                $response->status(),
                (string) ($response->json('error.code') ?? '')
            );
        }

        return (array) $response->json();
    }
}
