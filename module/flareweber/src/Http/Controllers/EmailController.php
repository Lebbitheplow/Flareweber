<?php

namespace FlareWeber\Http\Controllers;

use FlareWeber\Mail\SiteMailer;
use FlareWeber\Models\Site;
use FlareWeber\Support\Handoff;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class EmailController extends Controller
{
    public function update(Request $request, Site $site)
    {
        $data = $request->validate([
            'provider' => ['required', Rule::in(['none', 'resend', 'cloudflare'])],
            'from' => ['required_unless:provider,none', 'nullable', 'string', 'max:250'],
            'reply_to' => 'sometimes|nullable|email|max:190',
            'resend_api_key' => ['sometimes', 'nullable', 'string', 'max:200', 'regex:/^re_[A-Za-z0-9_]+$/'],
        ]);

        $from = trim((string) ($data['from'] ?? ''));
        if ($from !== '' && !self::isMailbox($from)) {
            throw ValidationException::withMessages(['from' => 'Use an address like orders@example.com or Shop <orders@example.com>.']);
        }
        if ($data['provider'] === 'resend' && empty($data['resend_api_key']) && (string) $site->secret('resend_api_key') === '') {
            throw ValidationException::withMessages(['resend_api_key' => 'Paste your Resend API key.']);
        }

        $settings = $site->settings ?? [];
        $settings['email'] = [
            'provider' => $data['provider'],
            'from' => $from,
            'reply_to' => (string) ($data['reply_to'] ?? $settings['email']['reply_to'] ?? ''),
        ];
        $site->forceFill(['settings' => $settings])->save();

        if (!empty($data['resend_api_key'])) {
            $site->putSecrets(['resend_api_key' => $data['resend_api_key']]);
        }

        return response()->json(SitePresenter::present($site->fresh()));
    }

    public function test(Request $request, Site $site, SiteMailer $mailer)
    {
        $data = $request->validate(['to' => 'required|email|max:190']);
        $name = (string) $site->name;
        $body = "This is a test email from {$name}. If you can read it, email is working.";

        try {
            $mailer->send($site, $data['to'], "Test email from {$name}", '<p>' . e($body) . '</p>', $body);
        } catch (\Throwable $e) {
            return response()->json(['error' => 'email_failed', 'message' => Handoff::sanitize($e->getMessage(), 300)], 502);
        }

        return response()->json(['ok' => true]);
    }

    private static function isMailbox(string $value): bool
    {
        if (preg_match('/[\r\n]/', $value) === 1) {
            return false;
        }
        $address = preg_match('/^[^<>]*<([^<>]+)>$/', $value, $match) === 1 ? $match[1] : $value;

        return filter_var(trim($address), FILTER_VALIDATE_EMAIL) !== false;
    }
}
