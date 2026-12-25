<?php

namespace FlareWeber\Admin;

use FlareWeber\Cloudflare\D1Database;
use FlareWeber\Models\Site;

/** Everyone who ordered or registered, one row per email address. */
class D1CustomersRepository
{
    private readonly D1Database $db;

    public function __construct(Site $site)
    {
        $this->db = new D1Database($site);
    }

    /** @return array<int, array<string, mixed>> */
    public function list(string $search = '', int $limit = 500): array
    {
        $sql = "WITH people AS (SELECT LOWER(email) AS email FROM orders WHERE email IS NOT NULL AND email <> '' "
            . 'UNION SELECT LOWER(email) FROM customers), '
            . "sales AS (SELECT LOWER(email) AS email, COUNT(*) AS orders, SUM(total_cents - COALESCE(refunded_cents, 0)) AS spent, "
            . 'MAX(created_at) AS last_order_at, MAX(currency) AS currency, MAX(customer_name) AS name FROM orders '
            . "WHERE payment_status IN ('paid', 'partially_refunded', 'refunded') GROUP BY LOWER(email)) "
            . 'SELECT p.email, COALESCE(c.name, s.name) AS name, COALESCE(s.orders, 0) AS orders, COALESCE(s.spent, 0) AS spent, '
            . 's.currency, s.last_order_at, c.id AS account_id FROM people p '
            . 'LEFT JOIN sales s ON s.email = p.email LEFT JOIN customers c ON LOWER(c.email) = p.email';

        $params = [];
        if (trim($search) !== '') {
            $sql .= " WHERE p.email LIKE ? ESCAPE '\\' OR COALESCE(c.name, s.name) LIKE ? ESCAPE '\\'";
            $params = array_fill(0, 2, D1OrdersRepository::like(trim($search)));
        }

        $rows = $this->db->query($sql . ' ORDER BY s.last_order_at IS NULL, s.last_order_at DESC, p.email LIMIT ?', [...$params, $limit]);

        return array_map(fn (array $row) => [
            'email' => (string) $row['email'],
            'name' => $row['name'] ?? null,
            'orders' => (int) $row['orders'],
            'spent_cents' => (int) $row['spent'],
            'currency' => (string) ($row['currency'] ?? InstallSettings::currency()),
            'last_order_at' => $row['last_order_at'] ?? null,
            'has_account' => isset($row['account_id']),
        ], $rows);
    }
}
