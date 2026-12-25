<?php

namespace FlareWeber\Admin;

use Illuminate\Support\Facades\DB;

/**
 * Settings that belong to Microweber itself (active template, shop currency)
 * and so apply to every site in this install.
 */
class InstallSettings
{
    /** Currencies offered in settings, all accepted by Stripe Checkout. */
    public const CURRENCIES = [
        'USD' => 'US dollar', 'EUR' => 'Euro', 'GBP' => 'British pound', 'AUD' => 'Australian dollar',
        'CAD' => 'Canadian dollar', 'JPY' => 'Japanese yen', 'NZD' => 'New Zealand dollar', 'CHF' => 'Swiss franc',
        'AED' => 'UAE dirham', 'ALL' => 'Albanian lek', 'AMD' => 'Armenian dram', 'ARS' => 'Argentine peso',
        'AZN' => 'Azerbaijani manat', 'BAM' => 'Bosnia and Herzegovina mark', 'BDT' => 'Bangladeshi taka',
        'BGN' => 'Bulgarian lev', 'BOB' => 'Bolivian boliviano', 'BRL' => 'Brazilian real',
        'BWP' => 'Botswana pula', 'CLP' => 'Chilean peso', 'CNY' => 'Chinese yuan', 'COP' => 'Colombian peso', 'CRC' => 'Costa Rican colon',
        'CZK' => 'Czech koruna', 'DKK' => 'Danish krone', 'DOP' => 'Dominican peso', 'DZD' => 'Algerian dinar',
        'EGP' => 'Egyptian pound', 'ETB' => 'Ethiopian birr', 'GEL' => 'Georgian lari', 'GTQ' => 'Guatemalan quetzal',
        'HKD' => 'Hong Kong dollar', 'HNL' => 'Honduran lempira', 'IDR' => 'Indonesian rupiah',
        'ILS' => 'Israeli shekel', 'INR' => 'Indian rupee', 'JMD' => 'Jamaican dollar', 'KES' => 'Kenyan shilling',
        'KRW' => 'South Korean won', 'KZT' => 'Kazakhstani tenge', 'LKR' => 'Sri Lankan rupee', 'MAD' => 'Moroccan dirham',
        'MDL' => 'Moldovan leu', 'MKD' => 'Macedonian denar', 'MUR' => 'Mauritian rupee', 'MXN' => 'Mexican peso',
        'MYR' => 'Malaysian ringgit', 'NAD' => 'Namibian dollar', 'NGN' => 'Nigerian naira',
        'NOK' => 'Norwegian krone', 'NPR' => 'Nepalese rupee', 'PEN' => 'Peruvian sol', 'PHP' => 'Philippine peso',
        'PKR' => 'Pakistani rupee', 'PLN' => 'Polish zloty', 'QAR' => 'Qatari riyal', 'RON' => 'Romanian leu',
        'RSD' => 'Serbian dinar', 'SAR' => 'Saudi riyal', 'SEK' => 'Swedish krona', 'SGD' => 'Singapore dollar',
        'THB' => 'Thai baht', 'TRY' => 'Turkish lira', 'TTD' => 'Trinidad and Tobago dollar',
        'TWD' => 'New Taiwan dollar', 'TZS' => 'Tanzanian shilling', 'UAH' => 'Ukrainian hryvnia',
        'UYU' => 'Uruguayan peso', 'VND' => 'Vietnamese dong', 'ZAR' => 'South African rand',
    ];

    public static function currency(): string
    {
        try {
            $value = strtoupper(trim((string) app()->option_manager->get('currency', 'payments')));
        } catch (\Throwable) {
            $value = '';
        }

        return preg_match('/^[A-Z]{3}$/', $value) === 1 ? $value : 'USD';
    }

    public static function setCurrency(string $code): void
    {
        \save_option('currency', $code, 'payments');
    }

    /** @return array<int, array{code: string, name: string}> */
    public static function currencies(): array
    {
        $list = [];
        foreach (self::CURRENCIES as $code => $name) {
            $list[] = ['code' => $code, 'name' => $name];
        }

        return $list;
    }

    /** @return array<int, array{code: string, name: string}> */
    public static function countries(): array
    {
        return DB::table('countries')->orderBy('name')->get(['code', 'name'])
            ->map(fn ($row) => ['code' => strtoupper((string) $row->code), 'name' => (string) $row->name])
            ->filter(fn (array $row) => preg_match('/^[A-Z]{2}$/', $row['code']) === 1)
            ->values()
            ->all();
    }

    public static function template(): string
    {
        $value = (string) app()->option_manager->get('current_template', 'template');

        return $value !== '' ? $value : 'default';
    }

    /** Switch the active template. Returns false when it isn't installed. */
    public static function setTemplate(string $id): bool
    {
        if (!in_array($id, array_column(self::templates(), 'id'), true)) {
            return false;
        }

        \save_option('current_template', $id, 'template');
        FreeLayouts::apply();
        if (function_exists('clearcache')) {
            \clearcache();
        }

        return true;
    }

    /** @return array<int, array{id: string, name: string, version: string|null, screenshot: string|null, active: bool}> */
    public static function templates(): array
    {
        $active = self::template();

        return array_values(array_map(fn (array $row) => [
            'id' => (string) $row['dir_name'],
            'name' => (string) ($row['name'] ?? $row['dir_name']),
            'version' => isset($row['version']) ? (string) $row['version'] : null,
            'screenshot' => isset($row['screenshot']) ? (string) $row['screenshot'] : null,
            'active' => (string) $row['dir_name'] === $active,
        ], array_filter((array) app()->template->site_templates(), 'is_array')));
    }
}
