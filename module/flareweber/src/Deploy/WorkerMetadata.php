<?php

namespace FlareWeber\Deploy;

use FlareWeber\Admin\InstallSettings;
use FlareWeber\Commerce\CommerceSettings;
use FlareWeber\Compiler\CompiledSite;
use FlareWeber\Models\Site;

/** Upload metadata for a site's Worker: bindings, vars, assets config. */
class WorkerMetadata
{
    /** @return array<string, mixed> */
    public static function build(Site $site, string $environment, CompiledSite $compiled): array
    {
        $preview = $environment === 'preview';
        $bindings = [['type' => 'assets', 'name' => 'ASSETS']];

        $d1Id = $site->d1DatabaseId();
        if (!$preview && $site->requiresD1() && $d1Id !== null) {
            $bindings[] = ['type' => 'd1', 'name' => 'DB', 'id' => $d1Id];
        }

        if ($site->requiresR2() && $site->r2_bucket_name) {
            $bindings[] = ['type' => 'r2_bucket', 'name' => 'MEDIA', 'bucket_name' => $site->r2_bucket_name];
        }

        $email = $site->emailSettings();
        $provider = !$preview && $email['ready'] ? $email['provider'] : 'none';
        if ($provider === 'cloudflare') {
            $bindings[] = ['type' => 'send_email', 'name' => 'EMAIL'];
        }

        foreach (self::vars($site, $preview, $provider, $email) as $name => $text) {
            $bindings[] = ['type' => 'plain_text', 'name' => $name, 'text' => $text];
        }

        return [
            'main_module' => 'worker.mjs',
            'compatibility_date' => (string) config('flareweber.cloudflare.worker_compatibility_date', '2026-12-01'),
            'compatibility_flags' => ['nodejs_compat'],
            'bindings' => $bindings,
            'keep_bindings' => ['secret_text', 'secret_key'],
            'assets' => ['config' => self::assetsConfig($site, $preview, $compiled)],
            'observability' => ['enabled' => true],
        ];
    }

    /**
     * @param array<string, mixed> $email
     * @return array<string, string>
     */
    private static function vars(Site $site, bool $preview, string $provider, array $email): array
    {
        $features = $site->features();
        if ($preview) {
            $features = ['ecommerce' => false, 'forms' => false, 'accounts' => false] + $features;
        }

        $vars = [
            'SITE_NAME' => (string) $site->name,
            'SITE_URL' => (string) ($preview ? $site->previewUrl() : $site->liveUrl()),
            'SITE_DOMAIN' => (string) ($site->domain ?? ''),
            'CURRENCY' => InstallSettings::currency(),
            'FEATURES' => self::json($features),
            'EMAIL_PROVIDER' => $provider,
        ];

        if (!$preview && $features['ecommerce']) {
            $vars['COMMERCE'] = self::json(CommerceSettings::read($site->settings['commerce'] ?? null));
        }

        if ($provider !== 'none') {
            $vars['EMAIL_FROM'] = $email['from'];
            $vars['EMAIL_REPLY_TO'] = $email['reply_to'];
            $vars['EMAIL_NOTIFY'] = (string) ($site->settings['contact_email'] ?? '');
        }

        if (!$preview && $site->domain && $site->altDomains() !== []) {
            $vars['ALT_DOMAINS'] = implode(',', $site->altDomains());
        }

        return $vars;
    }

    /** @return array<string, mixed> */
    private static function assetsConfig(Site $site, bool $preview, CompiledSite $compiled): array
    {
        $config = WorkerUploader::ASSETS_CONFIG;
        $config['_headers'] = self::headers($preview);

        $redirects = (string) ($compiled->manifest['redirects'] ?? '');
        if ($redirects !== '') {
            $config['_redirects'] = $redirects;
        }

        // Pages skip the Worker, so an extra hostname can only redirect when
        // the Worker sees every request first.
        if (!$preview && $site->domain && $site->altDomains() !== []) {
            $config['run_worker_first'] = true;
        }

        return $config;
    }

    private static function headers(bool $preview): string
    {
        $all = [
            'X-Content-Type-Options: nosniff',
            'Referrer-Policy: strict-origin-when-cross-origin',
            'X-Frame-Options: SAMEORIGIN',
        ];
        if ($preview) {
            $all[] = 'X-Robots-Tag: noindex';
        }

        return "/*\n  " . implode("\n  ", $all) . "\n"
            . "/userfiles/*\n  Cache-Control: public, max-age=86400\n"
            . "/fw/vendor/*\n  Cache-Control: public, max-age=604800\n";
    }

    private static function json(array $value): string
    {
        return (string) json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
