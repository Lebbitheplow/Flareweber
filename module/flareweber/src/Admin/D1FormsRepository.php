<?php

namespace FlareWeber\Admin;

use FlareWeber\Cloudflare\D1Database;
use FlareWeber\Models\Site;

/** Messages visitors sent through the site's forms. */
class D1FormsRepository
{
    private readonly D1Database $db;

    public function __construct(Site $site)
    {
        $this->db = new D1Database($site);
    }

    /** @return array{entries: array<int, array<string, mixed>>, next_before: int|null} */
    public function page(?string $form, bool $unread, ?int $before, int $limit = 50): array
    {
        $where = [];
        $params = [];
        if ($form !== null && $form !== '') {
            $where[] = 'form = ?';
            $params[] = $form;
        }
        if ($unread) {
            $where[] = 'read_at IS NULL';
        }
        if ($before !== null) {
            $where[] = 'id < ?';
            $params[] = $before;
        }

        $rows = $this->db->query(
            'SELECT id, form, data_json, created_at, read_at FROM form_entries'
            . ($where !== [] ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY id DESC LIMIT ?',
            [...$params, $limit + 1]
        );
        $more = count($rows) > $limit;
        $rows = array_slice($rows, 0, $limit);

        return [
            'entries' => array_map($this->present(...), $rows),
            'next_before' => $more ? (int) end($rows)['id'] : null,
        ];
    }

    /** @return array<int, array{name: string, total: int, unread: int}> */
    public function forms(): array
    {
        return array_map(fn (array $row) => [
            'name' => (string) $row['form'],
            'total' => (int) $row['total'],
            'unread' => (int) $row['unread'],
        ], $this->db->query(
            'SELECT form, COUNT(*) AS total, SUM(CASE WHEN read_at IS NULL THEN 1 ELSE 0 END) AS unread '
            . 'FROM form_entries GROUP BY form ORDER BY form'
        ));
    }

    public function unreadCount(): int
    {
        return (int) ($this->db->query('SELECT COUNT(*) AS c FROM form_entries WHERE read_at IS NULL')[0]['c'] ?? 0);
    }

    /** @return array<string, mixed>|null */
    public function markRead(int $id, bool $read): ?array
    {
        $this->db->query(
            'UPDATE form_entries SET read_at = ' . ($read ? "COALESCE(read_at, datetime('now'))" : 'NULL') . ' WHERE id = ?',
            [$id]
        );
        $rows = $this->db->query('SELECT id, form, data_json, created_at, read_at FROM form_entries WHERE id = ?', [$id]);

        return $rows === [] ? null : $this->present($rows[0]);
    }

    public function delete(int $id): void
    {
        $this->db->query('DELETE FROM form_entries WHERE id = ?', [$id]);
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function present(array $row): array
    {
        $data = json_decode((string) $row['data_json'], true);

        return [
            'id' => (int) $row['id'],
            'form' => (string) $row['form'],
            'data' => (object) (is_array($data) ? $data : []),
            'created_at' => $row['created_at'] ?? null,
            'read' => !empty($row['read_at']),
        ];
    }
}
