<?php

namespace FlareWeber\Mail;

use FlareWeber\Cloudflare\CloudflareClient;
use FlareWeber\Models\Site;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/** Sends email from this computer with the provider the site is set up with. */
class SiteMailer
{
    public function send(Site $site, string $to, string $subject, string $html, string $text): void
    {
        $email = $site->emailSettings();
        if (!$email['ready']) {
            throw new RuntimeException('Email is not set up for this site.');
        }

        $message = array_filter([
            'from' => $email['from'],
            'to' => [$to],
            'subject' => $subject,
            'html' => $html,
            'text' => $text,
            'reply_to' => $email['reply_to'],
        ], fn ($value) => $value !== '');

        if ($email['provider'] === 'cloudflare') {
            $connection = $site->cloudflareConnection ?? throw new RuntimeException('Connect Cloudflare first.');
            CloudflareClient::forConnection($connection)
                ->post("/accounts/{$connection->account_id}/email/sending/send", $message);

            return;
        }

        $response = Http::withToken((string) $site->secret('resend_api_key'))
            ->acceptJson()->timeout(20)
            ->post('https://api.resend.com/emails', $message);

        if (!$response->successful()) {
            throw new RuntimeException((string) ($response->json('message') ?? 'Resend answered HTTP ' . $response->status() . '.'));
        }
    }
}
