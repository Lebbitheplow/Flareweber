<?php

namespace FlareWeber\Http\Controllers\Admin;

use FlareWeber\Admin\D1CustomersRepository;
use FlareWeber\Admin\D1OrdersRepository;
use FlareWeber\Admin\InstallSettings;
use FlareWeber\Commerce\InventorySync;
use FlareWeber\Mail\ShippingNotice;
use FlareWeber\Mail\SiteMailer;
use FlareWeber\Models\Site;
use FlareWeber\Stripe\StripeAmount;
use FlareWeber\Support\Csv;
use FlareWeber\Support\Handoff;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

class OrdersController extends LiveDataController
{
    private const EXPORT_PAGE = 200;

    public function index(Request $request, Site $site): Response
    {
        $data = $this->validated($request, [
            'status' => ['sometimes', 'nullable', Rule::in(D1OrdersRepository::FILTERS)],
            'q' => 'sometimes|nullable|string|max:100',
            'before' => 'sometimes|nullable|integer|min:1',
            'limit' => 'sometimes|nullable|integer|min:1|max:200',
        ]);

        return $this->live($site, function () use ($site, $data) {
            $orders = new D1OrdersRepository($site);

            return response()->json($orders->page(
                $data['status'] ?? 'all',
                (string) ($data['q'] ?? ''),
                isset($data['before']) ? (int) $data['before'] : null,
                (int) ($data['limit'] ?? 50)
            ) + [
                'counts' => $orders->counts(),
                'sales_today_cents' => $orders->salesTodayCents(),
                'currency' => InstallSettings::currency(),
            ]);
        });
    }

    public function show(Site $site, int $id): Response
    {
        return $this->live($site, function () use ($site, $id) {
            $order = (new D1OrdersRepository($site))->find($id);

            return $order === null ? $this->notFound() : response()->json($order);
        });
    }

    public function update(Request $request, Site $site, int $id, SiteMailer $mailer): Response
    {
        $data = $this->validated($request, [
            'status' => ['required', 'string', Rule::in(array_keys(D1OrdersRepository::TRANSITIONS))],
            'tracking_number' => 'sometimes|nullable|string|max:100',
            'tracking_url' => ['sometimes', 'nullable', 'string', 'max:500', 'url:http,https'],
            'notify' => 'sometimes|boolean',
        ]);

        return $this->live($site, function () use ($site, $id, $data, $mailer) {
            $orders = new D1OrdersRepository($site);
            $order = $orders->find($id);
            if ($order === null) {
                return $this->notFound();
            }
            if (!in_array($order['status'], D1OrdersRepository::TRANSITIONS[$data['status']], true)) {
                return response()->json([
                    'error' => 'invalid_status',
                    'message' => "An order that is {$order['status']} can't be changed to {$data['status']}.",
                ], 409);
            }

            $orders->updateStatus($id, $data['status'], array_intersect_key(
                $data,
                $data['status'] === 'fulfilled' ? ['tracking_number' => 1, 'tracking_url' => 1] : []
            ));
            $order = $orders->find($id);

            return response()->json($order + (!empty($data['notify']) && $data['status'] === 'fulfilled'
                ? $this->notify($site, $order, $mailer)
                : ['notified' => false]));
        });
    }

    public function refund(Request $request, Site $site, int $id): Response
    {
        $data = $this->validated($request, [
            'amount_cents' => 'sometimes|nullable|integer|min:1',
            'restock' => 'sometimes|boolean',
        ]);

        return $this->live($site, fn () => $this->stripe($site, function ($stripe) use ($site, $id, $data) {
            $orders = new D1OrdersRepository($site);
            $order = $orders->find($id);
            $payment = $orders->payment($id);
            if ($order === null || $payment === null) {
                return $this->notFound();
            }
            if ($payment['intent'] === '' || $payment['refundable'] === 0) {
                return response()->json(['error' => 'not_refundable', 'message' => 'There is nothing left to refund on this order.'], 409);
            }

            $amount = (int) ($data['amount_cents'] ?? $payment['refundable']);
            if ($amount > $payment['refundable']) {
                return response()->json([
                    'error' => 'validation_failed',
                    'errors' => ['amount_cents' => ['That is more than what is left to refund.']],
                ], 422);
            }

            // Currencies without decimals can only refund whole units.
            $units = StripeAmount::to($amount, $order['currency']);
            $amount = min(StripeAmount::from($units, $order['currency']), $payment['refundable']);

            // The key includes what was refunded before, so a repeated click
            // can't refund twice but a second partial refund still works.
            $refund = $stripe->post('/refunds', [
                'payment_intent' => $payment['intent'],
                'amount' => $units,
                'reason' => 'requested_by_customer',
            ], "flareweber-refund-{$site->id}-{$id}-{$payment['refunded']}-{$amount}");

            if (in_array($refund['status'] ?? '', ['failed', 'canceled'], true)) {
                return response()->json(['error' => 'stripe_error', 'message' => 'Stripe could not refund this payment.'], 422);
            }

            $orders->recordRefund($id, $payment['refunded'] + $amount, $amount === $payment['refundable']);
            if (!empty($data['restock'])) {
                $orders->restock($id);
            }

            return response()->json($orders->find($id));
        }));
    }

    public function exportCsv(Site $site): Response
    {
        return $this->live($site, function () use ($site) {
            $orders = new D1OrdersRepository($site);
            $first = $orders->page('all', '', null, self::EXPORT_PAGE);

            $rows = (function () use ($orders, $first) {
                for ($page = $first; ; $page = $orders->page('all', '', $page['next_before'], self::EXPORT_PAGE)) {
                    foreach ($page['orders'] as $order) {
                        yield $this->csvRow($order);
                    }
                    if ($page['next_before'] === null) {
                        return;
                    }
                }
            })();

            return Csv::download('orders-' . date('Y-m-d') . '.csv', [
                'Order', 'Date', 'Status', 'Payment', 'Name', 'Email', 'Phone', 'Items', 'Subtotal', 'Shipping', 'Tax',
                'Discount', 'Total', 'Refunded', 'Currency', 'Shipping method', 'Address', 'Tracking number',
            ], $rows);
        });
    }

    public function customers(Request $request, Site $site): Response
    {
        return $this->live($site, fn () => response()->json(
            (new D1CustomersRepository($site))->list((string) $request->query('q', ''))
        ));
    }

    public function customersCsv(Site $site): Response
    {
        return $this->live($site, function () use ($site) {
            $rows = array_map(fn (array $c) => [
                $c['name'], $c['email'], $c['orders'], Csv::money($c['spent_cents']), $c['currency'],
                $c['last_order_at'], $c['has_account'] ? 'yes' : 'no',
            ], (new D1CustomersRepository($site))->list('', 100000));

            return Csv::download('customers-' . date('Y-m-d') . '.csv', [
                'Name', 'Email', 'Orders', 'Spent', 'Currency', 'Last order', 'Has account',
            ], $rows);
        });
    }

    public function pullInventory(Site $site, InventorySync $inventory): Response
    {
        return $this->live($site, fn () => response()->json($inventory->pull($site)));
    }

    /** @return array{notified: bool, notify_error?: string} */
    private function notify(Site $site, array $order, SiteMailer $mailer): array
    {
        if (empty($order['email'])) {
            return ['notified' => false, 'notify_error' => 'This order has no email address.'];
        }

        try {
            $mail = ShippingNotice::build((string) $site->name, $order);
            $mailer->send($site, (string) $order['email'], $mail['subject'], $mail['html'], $mail['text']);
        } catch (\Throwable $e) {
            return ['notified' => false, 'notify_error' => Handoff::sanitize($e->getMessage())];
        }

        return ['notified' => true];
    }

    /** @return array<int, scalar|null> */
    private function csvRow(array $order): array
    {
        $address = $order['shipping_address']['address'] ?? [];

        return [
            $order['id'], $order['created_at'], $order['status'], $order['payment_status'], $order['customer_name'],
            $order['email'], $order['phone'],
            implode('; ', array_map(fn (array $item) => $item['quantity'] . ' x ' . $item['title'], $order['items'])),
            Csv::money($order['subtotal_cents']), Csv::money($order['shipping_cents']), Csv::money($order['tax_cents']),
            Csv::money($order['discount_cents']), Csv::money($order['total_cents']), Csv::money($order['refunded_cents']),
            $order['currency'], $order['shipping_method'],
            implode(', ', array_filter(array_map(fn (string $k) => $address[$k] ?? null, [
                'line1', 'line2', 'postal_code', 'city', 'state', 'country',
            ]))),
            $order['tracking_number'],
        ];
    }
}
