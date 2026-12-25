<?php

namespace FlareWeber\Http\Controllers\Admin;

use FlareWeber\Admin\ContentRepository;
use FlareWeber\Admin\D1FormsRepository;
use FlareWeber\Admin\InstallSettings;
use FlareWeber\Admin\MediaRepository;
use FlareWeber\Http\Controllers\SitePresenter;
use FlareWeber\Admin\D1OrdersRepository;
use FlareWeber\Admin\ProductRepository;
use FlareWeber\Admin\SiteResolver;
use FlareWeber\Models\Site;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardController extends ApiController
{
    public function index(
        Request $request,
        ContentRepository $content,
        ProductRepository $products,
        MediaRepository $media
    ): JsonResponse {
        $site = SiteResolver::fromRequest($request);
        if ($site === SiteResolver::NOT_FOUND) {
            return $this->notFound('site_not_found');
        }

        $latest = $site?->latestDeployment();
        $live = $site ? $this->liveNumbers($site) : null;

        return response()->json([
            'pages' => $content->count('page'),
            'posts' => $content->count('post'),
            'products' => $products->count(),
            'media' => $media->count(),
            'orders_open' => $live['orders_open'] ?? null,
            'sales_today_cents' => $live['sales_today_cents'] ?? null,
            'forms_unread' => $live['forms_unread'] ?? null,
            'currency' => InstallSettings::currency(),
            'low_stock' => $products->lowStock(),
            'unpublished_changes' => $content->changesSince($site?->published_at),
            'latest_deployment' => $latest ? SitePresenter::deployment($latest) : null,
            'site' => $site ? SiteResolver::present($site) : null,
        ]);
    }

    /** @return array{orders_open: int, sales_today_cents: int, forms_unread: int}|null null when offline or not published */
    private function liveNumbers(Site $site): ?array
    {
        $orders = new D1OrdersRepository($site);
        if (!$orders->available()) {
            return null;
        }

        try {
            return [
                'orders_open' => $orders->counts()['open'],
                'sales_today_cents' => $orders->salesTodayCents(),
                'forms_unread' => (new D1FormsRepository($site))->unreadCount(),
            ];
        } catch (\Throwable) {
            return null;
        }
    }
}
