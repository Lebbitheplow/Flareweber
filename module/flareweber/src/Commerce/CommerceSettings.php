<?php

namespace FlareWeber\Commerce;

use InvalidArgumentException;

/** Shipping, tax and checkout options, in the shape the Worker reads from COMMERCE. */
final class CommerceSettings
{
    private const MAX_ZONES = 30;

    /** Stripe Checkout shows at most five shipping rates. */
    private const MAX_RATES = 5;

    /** Countries Stripe Checkout can't ship to. */
    private const UNSUPPORTED = ['AS', 'CX', 'CC', 'CU', 'HM', 'IR', 'KP', 'MH', 'FM', 'NF', 'MP', 'PW', 'SD', 'SY', 'UM', 'VI'];

    /** @return array<string, mixed> */
    public static function defaults(): array
    {
        return [
            'shipping' => ['enabled' => false, 'zones' => []],
            'tax' => ['automatic' => false, 'behavior' => 'exclusive'],
            'promotion_codes' => true,
            'collect_phone' => false,
        ];
    }

    /** @return array<string, mixed> stored settings with defaults filled in */
    public static function read(mixed $stored): array
    {
        try {
            return self::clean(is_array($stored) ? $stored : []);
        } catch (InvalidArgumentException) {
            return self::defaults();
        }
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public static function clean(array $input): array
    {
        $shipping = (array) ($input['shipping'] ?? []);
        $tax = (array) ($input['tax'] ?? []);

        $zones = [];
        $ids = [];
        $countriesSeen = [];
        foreach (array_values((array) ($shipping['zones'] ?? [])) as $index => $zone) {
            $zones[] = self::zone((array) $zone, $index, $ids, $countriesSeen);
        }

        if (count($zones) > self::MAX_ZONES) {
            throw new InvalidArgumentException('A shop can have up to ' . self::MAX_ZONES . ' shipping zones.');
        }

        $enabled = (bool) ($shipping['enabled'] ?? false);
        if ($enabled && $zones === []) {
            throw new InvalidArgumentException('Add at least one shipping zone before turning shipping on.');
        }

        return [
            'shipping' => ['enabled' => $enabled, 'zones' => $zones],
            'tax' => [
                'automatic' => (bool) ($tax['automatic'] ?? false),
                'behavior' => ($tax['behavior'] ?? '') === 'inclusive' ? 'inclusive' : 'exclusive',
            ],
            'promotion_codes' => (bool) ($input['promotion_codes'] ?? true),
            'collect_phone' => (bool) ($input['collect_phone'] ?? false),
        ];
    }

    /**
     * @param array<string, mixed> $zone
     * @param array<string, true> $ids
     * @param array<string, string> $countriesSeen country => zone name
     * @return array<string, mixed>
     */
    private static function zone(array $zone, int $index, array &$ids, array &$countriesSeen): array
    {
        $name = self::text($zone['name'] ?? '', 'Every shipping zone needs a name.');
        $countries = [];

        foreach ((array) ($zone['countries'] ?? []) as $code) {
            $code = strtoupper(trim((string) $code));
            if (preg_match('/^[A-Z]{2}$/', $code) !== 1) {
                throw new InvalidArgumentException("\"{$code}\" is not a two letter country code.");
            }
            if (in_array($code, self::UNSUPPORTED, true)) {
                throw new InvalidArgumentException("Stripe can't collect shipping addresses in {$code}.");
            }
            if (isset($countriesSeen[$code]) && $countriesSeen[$code] !== $name) {
                throw new InvalidArgumentException("{$code} is in both \"{$countriesSeen[$code]}\" and \"{$name}\".");
            }
            $countriesSeen[$code] = $name;
            $countries[$code] = $code;
        }

        if ($countries === []) {
            throw new InvalidArgumentException("Pick at least one country for \"{$name}\".");
        }

        $rates = [];
        $rateIds = [];
        foreach (array_values((array) ($zone['rates'] ?? [])) as $rateIndex => $rate) {
            $rates[] = self::rate((array) $rate, $rateIndex, $name, $rateIds);
        }

        if ($rates === [] || count($rates) > self::MAX_RATES) {
            throw new InvalidArgumentException("\"{$name}\" needs between 1 and " . self::MAX_RATES . ' shipping rates.');
        }

        return [
            'id' => self::uniqueId($zone['id'] ?? null, 'zone-' . ($index + 1), $ids),
            'name' => $name,
            'countries' => array_values($countries),
            'rates' => $rates,
        ];
    }

    /**
     * @param array<string, mixed> $rate
     * @param array<string, true> $ids
     * @return array<string, mixed>
     */
    private static function rate(array $rate, int $index, string $zone, array &$ids): array
    {
        $min = self::days($rate['min_days'] ?? null);
        $max = self::days($rate['max_days'] ?? null);
        if ($min !== null && $max !== null && $min > $max) {
            throw new InvalidArgumentException("In \"{$zone}\", the shortest delivery time is longer than the longest.");
        }

        $free = $rate['free_over_cents'] ?? null;

        return [
            'id' => self::uniqueId($rate['id'] ?? null, 'rate-' . ($index + 1), $ids),
            'name' => self::text($rate['name'] ?? '', "Every shipping rate in \"{$zone}\" needs a name."),
            'amount_cents' => self::cents($rate['amount_cents'] ?? 0),
            'free_over_cents' => $free === null || $free === '' ? null : self::cents($free),
            'min_days' => $min,
            'max_days' => $max,
        ];
    }

    private static function cents(mixed $value): int
    {
        if (!is_numeric($value) || $value < 0 || $value > 99999999) {
            throw new InvalidArgumentException('Shipping amounts must be zero or more.');
        }

        return (int) $value;
    }

    private static function days(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (!is_numeric($value) || $value < 1 || $value > 365) {
            throw new InvalidArgumentException('Delivery times must be between 1 and 365 days.');
        }

        return (int) $value;
    }

    private static function text(mixed $value, string $error): string
    {
        $value = is_scalar($value) ? trim((string) $value) : '';
        if ($value === '') {
            throw new InvalidArgumentException($error);
        }

        return mb_substr($value, 0, 100);
    }

    /** @param array<string, true> $taken */
    private static function uniqueId(mixed $given, string $fallback, array &$taken): string
    {
        $id = is_string($given) && preg_match('/^[A-Za-z0-9_-]{1,40}$/', $given) === 1 ? $given : $fallback;
        $base = $id;
        for ($n = 2; isset($taken[$id]); $n++) {
            $id = $base . '-' . $n;
        }
        $taken[$id] = true;

        return $id;
    }
}
