<?php

namespace FlareWeber\Http\Controllers;

use FlareWeber\Admin\InstallSettings;
use FlareWeber\Commerce\CommerceSettings;
use FlareWeber\Models\Deployment;
use FlareWeber\Models\Site;

/** Site JSON for the admin app. Manifests and secrets are never included. */
final class SitePresenter
{
    /** Settings the admin app may write. Everything else is internal. */
    public const EDITABLE_SETTINGS = [
        'ecommerce', 'forms', 'media', 'contact_email', 'sync_inventory', 'skip_validation', 'search', 'accounts',
    ];

    private const READ_ONLY_SETTINGS = [
        'stripe_connect_ready', 'stripe_charges_enabled', 'stripe_livemode',
    ];

    /** @return array<string, mixed> */
    public static function present(Site $site): array
    {
        $latest = $site->latestDeployment();
        $connection = $site->cloudflareConnection;
        $settings = $site->settings ?? [];

        return [
            'id' => $site->id,
            'name' => $site->name,
            'domain' => $site->domain,
            'alt_domains' => $site->altDomains(),
            'worker' => $site->worker_name,
            'cloudflare_connected' => $connection !== null && $connection->isConnected(),
            'cloudflare_connection_id' => $site->cloudflare_connection_id,
            'stripe_connected' => $site->stripeMethod() !== null,
            'stripe_method' => $site->stripeMethod(),
            'stripe_account_id' => $settings['stripe_account_id'] ?? null,
            'settings' => array_intersect_key($settings, array_flip([...self::EDITABLE_SETTINGS, ...self::READ_ONLY_SETTINGS])) + [
                'currency' => InstallSettings::currency(),
                'template' => InstallSettings::template(),
                'commerce' => CommerceSettings::read($settings['commerce'] ?? null),
                'redirects' => $site->redirects(),
                'features' => $site->features(),
            ],
            'email' => $site->emailSettings(),
            'ecommerce' => $site->requiresEcommerce(),
            'published_at' => $site->published_at?->toIso8601String(),
            'live_url' => $site->liveUrl(),
            'preview_url' => $site->previewUrl(),
            'shared_content_with' => max(0, Site::query()->count() - 1),
            'resources' => [
                'worker' => $site->worker_name,
                'preview_worker' => $site->preview_worker_name,
                'd1' => $site->d1_database_name,
                'r2' => $site->r2_bucket_name,
                'workers_dev_url' => $site->workersDevUrl(),
                'zone_id' => $settings['zone_id'] ?? null,
            ],
            'latest_deployment' => $latest ? self::deployment($latest) : null,
            'created_at' => $site->created_at?->toIso8601String(),
            'updated_at' => $site->updated_at?->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    public static function deployment(Deployment $deployment): array
    {
        return [
            'id' => $deployment->id,
            'version' => $deployment->version,
            'environment' => $deployment->environment,
            'status' => $deployment->status,
            'url' => $deployment->url,
            'created_at' => $deployment->created_at?->toIso8601String(),
            'finished_at' => $deployment->finished_at?->toIso8601String(),
        ];
    }
}
