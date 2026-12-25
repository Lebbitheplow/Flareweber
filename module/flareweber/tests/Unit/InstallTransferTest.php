<?php

namespace FlareWeber\Tests\Unit;

use FlareWeber\Migration\InstallTransfer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class InstallTransferTest extends TestCase
{
    /** @return array<string, array{string, string, bool}> */
    public static function options(): array
    {
        return [
            'site title' => ['website', 'website_title', true],
            'favicon' => ['website', 'favicon_image', true],
            'theme colour' => ['mw-template-big', 'primaryColor', true],
            'footer module' => ['footer-layout-social-links--1', 'facebook_url', true],
            'logo module' => ['logo', 'logoimage', true],
            'path of the old computer' => ['website', 'app_base_path', false],
            'proxies' => ['website', 'trust_proxies', false],
            'payment gateway' => ['payments', 'paypal_email', false],
            'mail server' => ['email', 'smtp_host', false],
            'credential in a theme group' => ['mw-template-big', 'maps_api_key', false],
            'group made up to look like the theme' => ["footer'; drop", 'x', false],
        ];
    }

    #[DataProvider('options')]
    public function testOnlyCarriesThePublicLookOfTheInstall(string $group, string $key, bool $allowed): void
    {
        $this->assertSame($allowed, InstallTransfer::allowed(['option_group' => $group, 'option_key' => $key, 'option_value' => 'v']));
    }

    public function testRejectsMalformedRows(): void
    {
        $this->assertFalse(InstallTransfer::allowed([]));
        $this->assertFalse(InstallTransfer::allowed(['option_group' => 'website', 'option_key' => ['website_title']]));
        $this->assertFalse(InstallTransfer::allowed(['option_group' => 'website', 'option_key' => 'website_title', 'option_value' => ['x']]));
    }
}
