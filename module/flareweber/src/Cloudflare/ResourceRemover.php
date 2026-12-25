<?php

namespace FlareWeber\Cloudflare;

use FlareWeber\Models\Site;
use FlareWeber\Support\Handoff;

/** Deletes what a site created on Cloudflare and reports on each part. */
class ResourceRemover
{
    public function __construct(private readonly CloudflareClient $client, private readonly string $accountId)
    {
    }

    /** @return array{worker: string, preview_worker: string, d1: string, r2: string, domains: string} */
    public function remove(Site $site): array
    {
        $account = "/accounts/{$this->accountId}";

        // Domains first, so none is left pointing at a deleted Worker.
        return [
            'domains' => $this->attempt($site->worker_name, fn () => $this->detachDomains((string) $site->worker_name)),
            'worker' => $this->attempt(
                $site->worker_name,
                fn () => $this->client->delete("{$account}/workers/scripts/{$site->worker_name}?force=true")
            ),
            'preview_worker' => $this->attempt(
                $site->preview_worker_name,
                fn () => $this->client->delete("{$account}/workers/scripts/{$site->preview_worker_name}?force=true")
            ),
            'd1' => $this->attempt(
                $site->d1DatabaseId(),
                fn () => $this->client->delete("{$account}/d1/database/{$site->d1DatabaseId()}")
            ),
            'r2' => $this->attempt($site->r2_bucket_name, fn () => $this->deleteBucket((string) $site->r2_bucket_name)),
        ];
    }

    public function detachDomains(string $worker, ?string $hostname = null): void
    {
        $path = "/accounts/{$this->accountId}/workers/domains";
        $query = array_filter(['service' => $worker, 'hostname' => $hostname]);

        foreach ($this->client->get($path, $query)['result'] ?? [] as $domain) {
            if (($domain['service'] ?? null) === $worker && ($hostname === null || ($domain['hostname'] ?? null) === $hostname)) {
                $this->client->delete($path . '/' . rawurlencode((string) $domain['id']));
            }
        }
    }

    /** Cloudflare only deletes empty buckets. */
    private function deleteBucket(string $bucket): void
    {
        $path = "/accounts/{$this->accountId}/r2/buckets/{$bucket}";

        foreach ($this->client->listR2Keys($this->accountId, $bucket) as $key) {
            $this->client->delete($path . '/objects/' . implode('/', array_map('rawurlencode', explode('/', $key))));
        }
        $this->client->delete($path);
    }

    private function attempt(?string $name, callable $delete): string
    {
        if ($name === null || $name === '') {
            return 'deleted'; // never created
        }

        try {
            $delete();
        } catch (\Throwable $e) {
            // Already gone counts as deleted.
            return preg_match('/not found|does not exist|\b404\b|\[10007\]|\[10006\]/i', $e->getMessage()) === 1
                ? 'deleted'
                : 'failed: ' . Handoff::sanitize($e->getMessage());
        }

        return 'deleted';
    }
}
