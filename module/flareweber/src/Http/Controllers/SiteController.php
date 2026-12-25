<?php

namespace FlareWeber\Http\Controllers;

use FlareWeber\Admin\InstallSettings;
use FlareWeber\Cloudflare\CloudflareClient;
use FlareWeber\Cloudflare\ResourceRemover;
use FlareWeber\Commerce\CommerceSettings;
use FlareWeber\Compiler\Redirects;
use FlareWeber\Models\CloudflareConnection;
use FlareWeber\Models\Site;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class SiteController extends Controller
{
    public function index()
    {
        return response()->json(
            Site::with('cloudflareConnection')->latest()->get()
                ->map(fn (Site $site) => SitePresenter::present($site))
        );
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string|max:120',
            'ecommerce' => 'sometimes|boolean',
            'forms' => 'sometimes|boolean',
            'media' => 'sometimes|boolean',
            'template' => 'nullable|string|max:120',
            'contact_email' => 'nullable|email|max:190',
            'cloudflare_connection_id' => 'nullable|integer|exists:flare_cloudflare_connections,id',
        ] + $this->settingsRules());

        $connection = isset($data['cloudflare_connection_id'])
            ? CloudflareConnection::find($data['cloudflare_connection_id'])
            : $this->latestConnectedConnection();

        $given = (array) ($data['settings'] ?? []);
        foreach (['ecommerce', 'forms', 'media', 'template', 'contact_email'] as $key) {
            if (isset($data[$key])) {
                $given[$key] = $data[$key];
            }
        }

        $site = Site::create([
            'user_id' => $request->user()?->id,
            'name' => $data['name'],
            'cloudflare_connection_id' => $connection?->id,
            'settings' => $this->mergeSettings([
                'ecommerce' => false, 'forms' => false, 'media' => true, 'contact_email' => null, 'sync_inventory' => true,
            ], $given),
        ]);

        return response()->json(SitePresenter::present($site->fresh()), 201);
    }

    public function show(Site $site)
    {
        return response()->json(SitePresenter::present($site));
    }

    public function update(Request $request, Site $site)
    {
        $data = $request->validate([
            'name' => 'sometimes|required|string|max:120',
            'cloudflare_connection_id' => 'sometimes|nullable|integer|exists:flare_cloudflare_connections,id',
            'settings' => 'sometimes|array',
        ] + $this->settingsRules());

        $update = array_intersect_key($data, ['name' => 1, 'cloudflare_connection_id' => 1]);
        if (array_key_exists('settings', $data)) {
            $update['settings'] = $this->mergeSettings($site->settings ?? [], (array) $data['settings']);
        }
        if ($update !== []) {
            $site->forceFill($update)->save();
        }

        return response()->json(SitePresenter::present($site->fresh()));
    }

    /** Remove the site from FlareWeber and, if asked, everything it created on Cloudflare. */
    public function destroy(Request $request, Site $site)
    {
        $data = $request->validate([
            'confirm' => 'required|string',
            'delete_resources' => 'sometimes|boolean',
        ]);

        if (trim($data['confirm']) !== trim((string) $site->name)) {
            throw ValidationException::withMessages(['confirm' => 'Type the site name exactly to delete it.']);
        }
        if ($site->runningDeployment() !== null) {
            return response()->json(['error' => 'deployment_in_progress', 'message' => 'Wait for the running publish to finish.'], 409);
        }

        $resources = array_fill_keys(['worker', 'preview_worker', 'd1', 'r2', 'domains'], 'kept');

        if (!empty($data['delete_resources'])) {
            $connection = $site->cloudflareConnection;
            if ($connection === null || !$connection->isConnected()) {
                return response()->json([
                    'error' => 'connect_cloudflare_first',
                    'message' => 'Connect Cloudflare again to delete what the site created there.',
                ], 409);
            }

            $resources = (new ResourceRemover(CloudflareClient::forConnection($connection), $connection->account_id))->remove($site);

            // Keep the site while something is left, so the delete can be retried.
            if (preg_grep('/^failed/', $resources) !== []) {
                return response()->json([
                    'error' => 'cloudflare_error',
                    'message' => 'Some parts could not be deleted. The site was kept so you can try again.',
                    'deleted' => false,
                    'resources' => $resources,
                ], 502);
            }
        }

        $site->forceFill(['secrets' => null])->save();
        $site->delete();

        return response()->json(['deleted' => true, 'resources' => $resources]);
    }

    /** @return array<string, mixed> */
    private function settingsRules(): array
    {
        return [
            'settings.ecommerce' => 'sometimes|boolean',
            'settings.forms' => 'sometimes|boolean',
            'settings.media' => 'sometimes|boolean',
            'settings.search' => 'sometimes|boolean',
            'settings.accounts' => 'sometimes|boolean',
            'settings.contact_email' => 'sometimes|nullable|email|max:190',
            'settings.sync_inventory' => 'sometimes|boolean',
            'settings.skip_validation' => 'sometimes|boolean',
            'settings.template' => 'sometimes|nullable|string|max:120',
            'settings.currency' => ['sometimes', 'string', Rule::in(array_keys(InstallSettings::CURRENCIES))],
            'settings.commerce' => 'sometimes|array',
            'settings.redirects' => 'sometimes|array',
        ];
    }

    /**
     * Apply allowed settings on top of the stored ones. Currency and template
     * go to Microweber, which is the only place they have an effect.
     *
     * @param array<string, mixed> $current
     * @param array<string, mixed> $incoming
     * @return array<string, mixed>
     */
    private function mergeSettings(array $current, array $incoming): array
    {
        try {
            if (array_key_exists('commerce', $incoming)) {
                $current['commerce'] = CommerceSettings::clean((array) $incoming['commerce']);
            }
        } catch (\InvalidArgumentException $e) {
            throw ValidationException::withMessages(['settings.commerce' => $e->getMessage()]);
        }
        try {
            if (array_key_exists('redirects', $incoming)) {
                $current['redirects'] = Redirects::clean((array) $incoming['redirects']);
            }
        } catch (\InvalidArgumentException $e) {
            throw ValidationException::withMessages(['settings.redirects' => $e->getMessage()]);
        }

        if (!empty($incoming['template']) && $incoming['template'] !== InstallSettings::template()
            && !InstallSettings::setTemplate((string) $incoming['template'])) {
            throw ValidationException::withMessages(['settings.template' => 'That template is not installed.']);
        }
        if (!empty($incoming['currency']) && $incoming['currency'] !== InstallSettings::currency()) {
            InstallSettings::setCurrency((string) $incoming['currency']);
        }

        $booleans = array_diff(SitePresenter::EDITABLE_SETTINGS, ['contact_email']);
        foreach (array_intersect_key($incoming, array_flip(SitePresenter::EDITABLE_SETTINGS)) as $key => $value) {
            $current[$key] = in_array($key, $booleans, true) ? (bool) $value : $value;
        }

        return $current;
    }

    private function latestConnectedConnection(): ?CloudflareConnection
    {
        return CloudflareConnection::query()
            ->where('status', 'connected')
            ->where('account_id', '!=', '')
            ->orderByDesc('id')
            ->first();
    }
}
