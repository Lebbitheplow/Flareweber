<?php

namespace FlareWeber\Admin;

use FlareWeber\Cloudflare\D1Database;
use FlareWeber\Models\Site;

/** Orders in the site's production D1 database (worker/schema.sql + migrations). */
class D1OrdersRepository
{
    /** Paid orders that still need someone to act on them. */
    public const OPEN_STATUSES = ['paid', 'processing', 'review'];

    public const FILTERS = ['open', 'paid', 'fulfilled', 'cancelled', 'refunded', 'pending', 'all'];

    /** new status => statuses it can follow */
    public const TRANSITIONS = [
        'fulfilled' => ['paid', 'processing', 'review', 'fulfilled'],
        'paid' => ['review', 'fulfilled', 'paid'],
        'cancelled' => ['pending', 'paid', 'processing', 'review'],
    ];

    private const COLUMNS = 'id, status, payment_status, email, customer_name, phone, total_cents, subtotal_cents, '
        . 'shipping_cents, tax_cents, discount_cents, refunded_cents, paid_cents, currency, created_at, fulfilled_at, '
        . 'shipping_method, shipping_json, tracking_number, tracking_url, stripe_payment_intent_id';

    private readonly D1Database $db;

    public function __construct(private readonly Site $site)
    {
        $this->db = new D1Database($site);
    }

    public function available(): bool
    {
        return $this->db->available();
    }

    /** @return array{orders: array<int, array<string, mixed>>, next_before: int|null} */
    public function page(string $filter = 'all', string $search = '', ?int $before = null, int $limit = 50): array
    {
        [$where, $params] = $this->filter($filter, $search);
        if ($before !== null) {
            $where[] = 'id < ?';
            $params[] = $before;
        }

        $rows = $this->db->query(
            'SELECT ' . self::COLUMNS . ' FROM orders'
            . ($where !== [] ? ' WHERE ' . implode(' AND ', $where) : '')
            . ' ORDER BY id DESC LIMIT ?',
            [...$params, $limit + 1]
        );
        $more = count($rows) > $limit;
        $rows = array_slice($rows, 0, $limit);

        return [
            'orders' => $this->present($rows),
            'next_before' => $more ? (int) end($rows)['id'] : null,
        ];
    }

    /** @return array<string, mixed>|null */
    public function find(int $id): ?array
    {
        $rows = $this->db->query('SELECT ' . self::COLUMNS . ' FROM orders WHERE id = ?', [$id]);

        return $rows === [] ? null : $this->present($rows)[0];
    }

    /** Payment reference and refundable amount, which the order JSON leaves out. */
    public function payment(int $id): ?array
    {
        $row = $this->db->query(
            'SELECT stripe_payment_intent_id, COALESCE(paid_cents, total_cents) AS paid, COALESCE(refunded_cents, 0) AS refunded, '
            . 'payment_status FROM orders WHERE id = ?',
            [$id]
        )[0] ?? null;

        return $row === null ? null : [
            'intent' => (string) ($row['stripe_payment_intent_id'] ?? ''),
            'refunded' => (int) $row['refunded'],
            'refundable' => in_array($row['payment_status'], ['paid', 'partially_refunded'], true)
                ? max(0, (int) $row['paid'] - (int) $row['refunded'])
                : 0,
        ];
    }

    /** @return array{open: int, pending: int, fulfilled: int, other: int} */
    public function counts(): array
    {
        $counts = ['open' => 0, 'pending' => 0, 'fulfilled' => 0, 'other' => 0];
        foreach ($this->db->query('SELECT status, COUNT(*) AS c FROM orders GROUP BY status') as $row) {
            $key = match (true) {
                in_array($row['status'], self::OPEN_STATUSES, true) => 'open',
                in_array($row['status'], ['pending', 'fulfilled'], true) => $row['status'],
                default => 'other',
            };
            $counts[$key] += (int) $row['c'];
        }

        return $counts;
    }

    /** Money taken since midnight in the install's time zone, refunds deducted. */
    public function salesTodayCents(): int
    {
        $rows = $this->db->query(
            "SELECT SUM(total_cents - COALESCE(refunded_cents, 0)) AS total FROM orders "
            . "WHERE payment_status IN ('paid', 'partially_refunded', 'refunded') AND created_at >= ?",
            [now()->startOfDay()->utc()->format('Y-m-d H:i:s')]
        );

        return (int) ($rows[0]['total'] ?? 0);
    }

    /** @param array{tracking_number?: string|null, tracking_url?: string|null} $tracking */
    public function updateStatus(int $id, string $status, array $tracking = []): void
    {
        $set = ['status = ?', "updated_at = datetime('now')"];
        $params = [$status];

        if ($status === 'fulfilled') {
            $set[] = "fulfilled_at = COALESCE(fulfilled_at, datetime('now'))";
        }
        foreach (['tracking_number', 'tracking_url'] as $column) {
            if (array_key_exists($column, $tracking)) {
                $set[] = $column . ' = ?';
                $params[] = $tracking[$column] !== '' ? $tracking[$column] : null;
            }
        }

        $this->db->query('UPDATE orders SET ' . implode(', ', $set) . ' WHERE id = ?', [...$params, $id]);
    }

    /**
     * Record a refund straight away. Stripe's webhook writes the same totals,
     * so it doesn't matter which one arrives first.
     */
    public function recordRefund(int $id, int $refundedTotal, bool $full): void
    {
        $this->db->query(
            "UPDATE orders SET refunded_cents = MAX(COALESCE(refunded_cents, 0), ?), payment_status = ?, "
            . "status = CASE WHEN ? = 1 THEN 'refunded' ELSE status END, updated_at = datetime('now') WHERE id = ?",
            [$refundedTotal, $full ? 'refunded' : 'partially_refunded', $full ? 1 : 0, $id]
        );
    }

    public function restock(int $id): void
    {
        $this->db->query(
            'UPDATE inventory SET quantity = quantity + (SELECT SUM(quantity) FROM order_items WHERE order_id = ? '
            . 'AND variant_id = inventory.variant_id) WHERE quantity >= 0 '
            . 'AND variant_id IN (SELECT variant_id FROM order_items WHERE order_id = ?)',
            [$id, $id]
        );
    }

    /** @return array{0: array<int, string>, 1: array<int, scalar>} */
    private function filter(string $filter, string $search): array
    {
        $where = [];
        $params = [];

        if ($filter === 'open') {
            $where[] = 'status IN (?, ?, ?)';
            $params = self::OPEN_STATUSES;
        } elseif ($filter === 'refunded') {
            $where[] = 'COALESCE(refunded_cents, 0) > 0';
        } elseif ($filter === 'cancelled') {
            $where[] = "status IN ('cancelled', 'expired')";
        } elseif ($filter !== 'all') {
            $where[] = 'status = ?';
            $params[] = $filter;
        }

        $search = trim($search);
        if ($search !== '') {
            $like = self::like($search);
            $where[] = "(CAST(id AS TEXT) = ? OR email LIKE ? ESCAPE '\\' OR customer_name LIKE ? ESCAPE '\\' "
                . "OR id IN (SELECT order_id FROM order_items WHERE title LIKE ? ESCAPE '\\' OR sku LIKE ? ESCAPE '\\'))";
            array_push($params, ltrim($search, '#'), $like, $like, $like, $like);
        }

        return [$where, $params];
    }

    public static function like(string $search): string
    {
        return '%' . addcslashes(mb_substr($search, 0, 100), '%_\\') . '%';
    }

    /**
     * @param array<int, array<string, mixed>> $rows
     * @return array<int, array<string, mixed>>
     */
    private function present(array $rows): array
    {
        $items = $this->items(array_map(fn (array $row) => (int) $row['id'], $rows));
        $dashboard = ($this->site->settings['stripe_livemode'] ?? true) ? 'https://dashboard.stripe.com/payments/'
            : 'https://dashboard.stripe.com/test/payments/';

        return array_map(function (array $row) use ($items, $dashboard) {
            $shipping = json_decode((string) ($row['shipping_json'] ?? ''), true);
            $intent = (string) ($row['stripe_payment_intent_id'] ?? '');

            return [
                'id' => (int) $row['id'],
                'status' => (string) $row['status'],
                'payment_status' => (string) ($row['payment_status'] ?? ''),
                'email' => $row['email'] ?? null,
                'customer_name' => $row['customer_name'] ?? null,
                'phone' => $row['phone'] ?? null,
                'total_cents' => (int) $row['total_cents'],
                'subtotal_cents' => self::cents($row, 'subtotal_cents'),
                'shipping_cents' => self::cents($row, 'shipping_cents'),
                'tax_cents' => self::cents($row, 'tax_cents'),
                'discount_cents' => self::cents($row, 'discount_cents'),
                'refunded_cents' => (int) ($row['refunded_cents'] ?? 0),
                'currency' => (string) $row['currency'],
                'created_at' => $row['created_at'] ?? null,
                'fulfilled_at' => $row['fulfilled_at'] ?? null,
                'shipping_method' => $row['shipping_method'] ?? null,
                'shipping_address' => is_array($shipping) ? $shipping : null,
                'tracking_number' => $row['tracking_number'] ?? null,
                'tracking_url' => $row['tracking_url'] ?? null,
                'stripe_url' => $intent !== '' ? $dashboard . rawurlencode($intent) : null,
                'items' => $items[(int) $row['id']] ?? [],
            ];
        }, $rows);
    }

    /**
     * @param array<int, int> $orderIds
     * @return array<int, array<int, array<string, mixed>>>
     */
    private function items(array $orderIds): array
    {
        $rows = $orderIds === [] ? [] : $this->db->queryIds(
            'SELECT oi.order_id, oi.variant_id, oi.quantity, oi.unit_price_cents, oi.title, oi.sku, '
            . 'pv.title AS variant_title, pv.sku AS variant_sku, pv.product_id, p.title AS product_title '
            . 'FROM order_items oi '
            . 'LEFT JOIN product_variants pv ON pv.id = oi.variant_id '
            . 'LEFT JOIN products p ON p.id = pv.product_id '
            . 'WHERE oi.order_id IN ({ids}) ORDER BY oi.id',
            $orderIds
        );

        $items = [];
        foreach ($rows as $row) {
            $items[(int) $row['order_id']][] = [
                'variant_id' => (int) $row['variant_id'],
                'product_id' => isset($row['product_id']) ? (int) $row['product_id'] : null,
                'title' => (string) ($row['title'] ?? $row['product_title'] ?? $row['variant_title'] ?? ''),
                'sku' => $row['sku'] ?? $row['variant_sku'] ?? null,
                'quantity' => (int) $row['quantity'],
                'unit_price_cents' => (int) $row['unit_price_cents'],
            ];
        }

        return $items;
    }

    /** @param array<string, mixed> $row */
    private static function cents(array $row, string $key): ?int
    {
        return isset($row[$key]) ? (int) $row[$key] : null;
    }
}
