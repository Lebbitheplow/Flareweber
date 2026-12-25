<?php

namespace FlareWeber\Http\Controllers\Admin;

use FlareWeber\Cloudflare\D1Database;
use FlareWeber\Models\Site;
use FlareWeber\Stripe\StripeApi;
use FlareWeber\Stripe\StripeApiException;
use FlareWeber\Support\Handoff;
use Symfony\Component\HttpFoundation\Response;

/** Shared error handling for screens that read the published site's data. */
abstract class LiveDataController extends ApiController
{
    /** @param callable(): Response $action */
    protected function live(Site $site, callable $action): Response
    {
        if (!(new D1Database($site))->available()) {
            return response()->json(['error' => 'no_database', 'message' => 'Publish the site first.'], 501);
        }

        try {
            return $action();
        } catch (StripeApiException $e) {
            return $this->stripeError($e);
        } catch (\Illuminate\Http\Exceptions\HttpResponseException $e) {
            throw $e;
        } catch (\Throwable $e) {
            if (preg_match('/no such (column|table)/i', $e->getMessage()) === 1) {
                return response()->json([
                    'error' => 'publish_required',
                    'message' => 'Publish the site once so its database gets the latest update.',
                ], 409);
            }

            return response()->json(['error' => 'cloudflare_error', 'message' => Handoff::sanitize($e->getMessage())], 502);
        }
    }

    /** @param callable(StripeApi): Response $action */
    protected function stripe(Site $site, callable $action): Response
    {
        $stripe = StripeApi::forSite($site);
        if ($stripe === null) {
            return response()->json(['error' => 'stripe_not_connected', 'message' => 'Connect Stripe first.'], 409);
        }

        try {
            return $action($stripe);
        } catch (StripeApiException $e) {
            return $this->stripeError($e);
        }
    }

    private function stripeError(StripeApiException $e): Response
    {
        if ($e->isPermissionError()) {
            return response()->json([
                'error' => 'stripe_permission',
                'message' => 'The connected Stripe key is not allowed to do this. Add the permission in Stripe, or connect another key.',
            ], 403);
        }

        return response()->json(['error' => 'stripe_error', 'message' => $e->getMessage()], $e->status === 404 ? 404 : 422);
    }
}
