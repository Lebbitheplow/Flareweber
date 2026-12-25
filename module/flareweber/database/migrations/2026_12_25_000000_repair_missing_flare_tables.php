<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/**
 * Microweber's installer finds migrations by class name. The first FlareWeber
 * migrations were anonymous classes, so the installer recorded them as run
 * without creating anything. Create what is missing on those installs.
 *
 * Keep every migration here a named class for the same reason.
 */
class RepairMissingFlareTables extends Migration
{
    private const MIGRATIONS = [
        'flare_sites' => [
            '2026_09_19_000001_create_flare_sites_table' => 'CreateFlareSitesTable',
            '2026_09_20_000001_add_secrets_to_flare_sites_table' => 'AddSecretsToFlareSitesTable',
            '2026_09_22_000001_add_media_manifest_to_flare_sites_table' => 'AddMediaManifestToFlareSitesTable',
        ],
        'flare_cloudflare_connections' => [
            '2026_09_19_000002_create_flare_cloudflare_connections_table' => 'CreateFlareCloudflareConnectionsTable',
            '2026_09_22_000002_add_method_and_subdomain_to_flare_cloudflare_connections_table' => 'AddMethodAndSubdomainToFlareCloudflareConnectionsTable',
        ],
        'flare_deployments' => [
            '2026_09_19_000003_create_flare_deployments_table' => 'CreateFlareDeploymentsTable',
            '2026_09_22_000003_add_steps_to_flare_deployments_table' => 'AddStepsToFlareDeploymentsTable',
        ],
    ];

    public function up(): void
    {
        foreach (self::MIGRATIONS as $table => $migrations) {
            if (Schema::hasTable($table)) {
                continue;
            }
            foreach ($migrations as $file => $class) {
                require_once __DIR__ . '/' . $file . '.php';
                (new $class())->up();
            }
        }
    }

    public function down(): void
    {
        // The original migrations drop their own tables.
    }
}
