<?php

namespace FlareWeber\Cloudflare;

use FlareWeber\Models\Site;

/** Parameterised queries against a site's production D1 database. */
class D1Database
{
    /** D1 accepts at most 100 bound values per statement. */
    public const MAX_PARAMS = 100;

    private ?CloudflareClient $client = null;

    public function __construct(private readonly Site $site)
    {
    }

    public function available(): bool
    {
        return $this->site->d1DatabaseId() !== null && $this->site->cloudflareConnection !== null;
    }

    /**
     * @param array<int, scalar|null> $params positional `?` bindings
     * @return array<int, array<string, mixed>>
     */
    public function query(string $sql, array $params = []): array
    {
        $connection = $this->site->cloudflareConnection;
        $this->client ??= CloudflareClient::forConnection($connection);

        $payload = $this->client->post(
            "/accounts/{$connection->account_id}/d1/database/{$this->site->d1DatabaseId()}/query",
            ['sql' => $sql, 'params' => array_values($params)]
        );

        return $payload['result'][0]['results'] ?? [];
    }

    /**
     * Run a statement once per chunk of ids. `{ids}` in the SQL becomes the
     * placeholders for that chunk.
     *
     * @param array<int, int> $ids
     * @return array<int, array<string, mixed>>
     */
    public function queryIds(string $sql, array $ids): array
    {
        $rows = [];
        foreach (array_chunk(array_values(array_unique($ids)), self::MAX_PARAMS) as $chunk) {
            $marks = implode(',', array_fill(0, count($chunk), '?'));
            array_push($rows, ...$this->query(str_replace('{ids}', $marks, $sql), $chunk));
        }

        return $rows;
    }
}
