<?php

namespace FlareWeber\Mail;

/** The "your order is on its way" email. */
final class ShippingNotice
{
    /**
     * @param array<string, mixed> $order as presented by D1OrdersRepository
     * @return array{subject: string, html: string, text: string}
     */
    public static function build(string $siteName, array $order): array
    {
        $number = (int) $order['id'];
        $lines = array_map(fn (array $item) => $item['quantity'] . ' x ' . $item['title'], $order['items'] ?? []);
        $tracking = trim((string) ($order['tracking_number'] ?? ''));
        $url = (string) ($order['tracking_url'] ?? '');
        $url = preg_match('#^https?://#i', $url) === 1 ? $url : '';
        $greeting = trim((string) ($order['customer_name'] ?? '')) !== '' ? 'Hi ' . trim((string) $order['customer_name']) . ',' : 'Hi,';
        $intro = "Your order #{$number} from {$siteName} is on its way.";

        $text = implode("\n", array_filter([
            $greeting, '', $intro, '', ...$lines, '',
            $tracking !== '' ? 'Tracking number: ' . $tracking : null,
            $url !== '' ? 'Track your parcel: ' . $url : null,
        ], fn ($line) => $line !== null));

        $html = '<div style="font-family:Arial,sans-serif;font-size:16px;line-height:1.5;color:#222;max-width:560px">'
            . '<p>' . self::escape($greeting) . '</p><p>' . self::escape($intro) . '</p>'
            . '<ul>' . implode('', array_map(fn (string $line) => '<li>' . self::escape($line) . '</li>', $lines)) . '</ul>'
            . ($tracking !== '' ? '<p>Tracking number: <strong>' . self::escape($tracking) . '</strong></p>' : '')
            . ($url !== '' ? '<p><a href="' . self::escape($url) . '">Track your parcel</a></p>' : '')
            . '</div>';

        return ['subject' => "Your order #{$number} has shipped", 'html' => $html, 'text' => $text];
    }

    private static function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
