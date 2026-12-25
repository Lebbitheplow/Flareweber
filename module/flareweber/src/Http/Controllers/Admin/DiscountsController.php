<?php

namespace FlareWeber\Http\Controllers\Admin;

use FlareWeber\Admin\InstallSettings;
use FlareWeber\Models\Site;
use FlareWeber\Stripe\DiscountService;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class DiscountsController extends LiveDataController
{
    public function index(Site $site): Response
    {
        return $this->stripe($site, fn ($stripe) => response()->json((new DiscountService($stripe))->list()));
    }

    public function store(Request $request, Site $site): Response
    {
        $data = $this->validated($request, [
            'code' => ['required', 'string', 'max:50', 'regex:/^[A-Za-z0-9_-]+$/'],
            'percent_off' => 'required_without:amount_off_cents|prohibits:amount_off_cents|nullable|numeric|gt:0|max:100',
            'amount_off_cents' => 'required_without:percent_off|nullable|integer|min:1',
            'expires_at' => 'sometimes|nullable|date|after:now',
            'max_redemptions' => 'sometimes|nullable|integer|min:1',
            'minimum_amount_cents' => 'sometimes|nullable|integer|min:1',
        ]);

        return $this->stripe($site, fn ($stripe) => response()->json(
            (new DiscountService($stripe))->create($data, InstallSettings::currency()),
            201
        ));
    }

    public function update(Request $request, Site $site, string $id): Response
    {
        $data = $this->validated($request, ['active' => 'required|boolean']);

        return $this->stripe($site, fn ($stripe) => response()->json(
            (new DiscountService($stripe))->setActive($id, (bool) $data['active'])
        ));
    }

    /** Stripe collects nothing while there is no tax registration, even with tax switched on. */
    public function taxStatus(Site $site): Response
    {
        return $this->stripe($site, function ($stripe) use ($site) {
            $registrations = count($stripe->get('/tax/registrations', ['status' => 'active', 'limit' => 100])['data'] ?? []);

            return response()->json([
                'registrations' => $registrations,
                'active' => $registrations > 0,
                'dashboard_url' => 'https://dashboard.stripe.com/'
                    . (($site->settings['stripe_livemode'] ?? true) ? '' : 'test/') . 'tax/registrations',
            ]);
        });
    }
}
