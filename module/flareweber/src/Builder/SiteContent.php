<?php

namespace FlareWeber\Builder;

use Carbon\Carbon;
use FlareWeber\Admin\CategoryRepository;
use FlareWeber\Admin\ListingPages;
use FlareWeber\Admin\MenuRepository;
use FlareWeber\Admin\ProductRepository;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** What the site holds, in the shape the section templates read. */
class SiteContent
{
    private const SYMBOLS = [
        'USD' => '$', 'EUR' => '€', 'GBP' => '£', 'AUD' => 'A$', 'CAD' => 'CA$', 'NZD' => 'NZ$', 'JPY' => '¥', 'INR' => '₹',
        'KRW' => '₩', 'BRL' => 'R$', 'MXN' => 'MX$', 'ILS' => '₪', 'VND' => '₫', 'PHP' => '₱', 'NGN' => '₦', 'UAH' => '₴',
    ];

    /** Currencies without cents. */
    private const WHOLE = ['JPY', 'KRW', 'CLP', 'VND'];

    /** @var array<string, mixed> */
    private array $cache = [];

    public function __construct(
        private readonly ProductRepository $products,
        private readonly CategoryRepository $categories,
        private readonly MenuRepository $menus,
        private readonly ListingPages $listings
    ) {
    }

    public static function name(): string
    {
        $name = trim((string) app()->option_manager->get('website_title', 'website'));

        return $name !== '' && $name !== 'Microweber' ? $name : 'My website';
    }

    /** @return array<string, string> page slug => address */
    public function links(): array
    {
        return $this->cache['links'] ??= array_map(
            fn (object $row) => (int) $row->is_home === 1 ? self::home() : self::local((string) app()->content_manager->link((int) $row->id)),
            DB::table('content')->where('content_type', 'page')
                ->where(fn ($q) => $q->whereNull('is_deleted')->orWhere('is_deleted', 0))
                ->whereNotNull('url')->where('url', '<>', '')->get(['id', 'url', 'is_home'])->keyBy('url')->all()
        );
    }

    /** @return array<string, mixed> everything sections with a `data` source can list */
    public function feeds(): array
    {
        return ['products' => $this->products(), 'posts' => $this->posts(), 'categories' => $this->productCategories()];
    }

    /** @return array<int, array<string, mixed>> visible products, newest first */
    public function products(): array
    {
        return $this->cache['products'] ??= array_values(array_map(fn (array $p) => [
            'id' => $p['id'],
            'title' => $p['title'],
            'url' => self::local((string) $p['url']),
            'image' => self::image($p['image'], $p['title']),
            'price' => self::money((float) $p['price'], $p['currency']),
            'was' => $p['compare_at_price'] !== null && $p['compare_at_price'] > $p['price'] ? self::money((float) $p['compare_at_price'], $p['currency']) : '',
            'soldOut' => $p['qty'] !== null && $p['qty'] <= 0,
            'options' => $p['has_variants'],
            'categories' => $p['category_ids'],
        ], array_filter($this->products->all(), fn (array $p) => $p['is_active'])));
    }

    /** @return array<int, array<string, mixed>> visible posts, newest first */
    public function posts(): array
    {
        if (isset($this->cache['posts'])) {
            return $this->cache['posts'];
        }

        $rows = DB::table('content')->where('content_type', 'post')->where('is_active', 1)
            ->where(fn ($q) => $q->whereNull('is_deleted')->orWhere('is_deleted', 0))
            ->orderByDesc('created_at')->orderByDesc('id')->limit(1000)
            ->get(['id', 'title', 'description', 'content', 'content_body', 'created_at']);
        $ids = $rows->pluck('id')->map(fn ($id) => (int) $id)->all();
        $images = DB::table('media')->where('rel_type', 'content')->whereIn('rel_id', $ids)->where('media_type', 'picture')
            ->orderBy('position')->orderBy('id')->get(['rel_id', 'filename'])->unique('rel_id')->pluck('filename', 'rel_id');
        $categories = app(\FlareWeber\Admin\ContentEditor::class)->categoryMap($ids);

        return $this->cache['posts'] = $rows->map(fn ($row) => [
            'id' => (int) $row->id,
            'title' => (string) $row->title,
            'url' => self::local((string) app()->content_manager->link((int) $row->id)),
            'image' => self::image($images[$row->id] ?? null, (string) $row->title),
            'date' => self::date($row->created_at),
            'summary' => Str::limit(self::plain((string) ($row->description ?: $row->content ?: $row->content_body)), 160),
            'categories' => $categories[(int) $row->id] ?? [],
        ])->all();
    }

    /** @return array<int, array<string, mixed>> product categories that hold something */
    public function productCategories(): array
    {
        return $this->cache['categories'] ??= array_map(function (array $category) {
            $image = null;
            foreach ($this->products() as $product) {
                if ($product['image'] !== null && in_array($category['id'], $product['categories'], true)) {
                    $image = $product['image'];
                    break;
                }
            }

            return ['id' => $category['id'], 'title' => $category['title'], 'url' => self::categoryUrl($category['id']), 'image' => $image];
        }, $this->used('product'));
    }

    /**
     * One page of the shop or blog overview.
     *
     * @return array<string, mixed>
     */
    public function listing(string $type, int $page = 1, int $categoryId = 0): array
    {
        $all = $type === 'product' ? $this->products() : $this->posts();
        $used = $this->used($type);
        $title = '';
        if ($categoryId > 0) {
            $below = $this->withChildren($categoryId, $type);
            $all = array_values(array_filter($all, fn (array $item) => array_intersect($below, $item['categories']) !== []));
            $title = (string) DB::table('categories')->where('id', $categoryId)->value('title');
        }

        $size = $type === 'product' ? 12 : 9;
        $pages = max(1, (int) ceil(count($all) / $size));
        $page = min(max(1, $page), $pages);
        $listId = $this->listings->find($type);
        $root = $listId === null ? '#' : self::local((string) app()->content_manager->link($listId));
        $address = $categoryId > 0 ? self::categoryUrl($categoryId) : $root;

        return [
            $type === 'product' ? 'products' : 'posts' => array_slice($all, ($page - 1) * $size, $size),
            'title' => $title,
            'chips' => $used === [] ? null : ['list' => [
                ['title' => 'All', 'url' => $root, 'current' => $categoryId === 0],
                ...array_map(fn (array $c) => ['title' => $c['title'], 'url' => self::categoryUrl($c['id']), 'current' => $c['id'] === $categoryId], $used),
            ]],
            'pages' => $pages < 2 ? null : ['list' => array_map(fn (int $n) => [
                'n' => $n, 'url' => $n === 1 ? $address : $address . '?page=' . $n, 'current' => $n === $page,
            ], range(1, $pages))],
        ];
    }

    /** @return array{title: string, url: string} the shop or blog page */
    public function listingPage(string $type): array
    {
        $id = $this->listings->find($type);

        return $id === null
            ? ['title' => 'Home', 'url' => self::home()]
            : ['title' => (string) DB::table('content')->where('id', $id)->value('title'), 'url' => self::local((string) app()->content_manager->link($id))];
    }

    /** @return array{id: int, title: string, url: string}|null */
    public function firstCategory(int $contentId): ?array
    {
        $ids = app(\FlareWeber\Admin\ContentEditor::class)->categoryIds($contentId);
        $row = $ids === [] ? null : DB::table('categories')->whereIn('id', $ids)->orderBy('id')->first(['id', 'title']);

        return $row === null ? null : ['id' => (int) $row->id, 'title' => (string) $row->title, 'url' => self::categoryUrl((int) $row->id)];
    }

    /** @return array<int, array<string, mixed>> links of a menu, two levels deep */
    public function menu(string $name, string $current = ''): array
    {
        $menu = array_column($this->cache['menus'] ??= $this->menus->all(), null, 'name')[$name] ?? null;
        $item = function (array $row) use ($current, &$item): array {
            $url = self::local($row['url']);

            return [
                'title' => $row['title'],
                'url' => $url,
                'current' => $current !== '' && rtrim($url, '/') === rtrim($current, '/'),
                'sub' => $row['children'] === [] ? null : ['list' => array_map($item, $row['children'])],
            ];
        };

        return array_map($item, $menu['items'] ?? []);
    }

    public static function home(): string
    {
        return rtrim((string) parse_url((string) \site_url(), PHP_URL_PATH), '/') . '/';
    }

    /** An address on this install without its host, so it survives a change of host. */
    public static function local(string $url): string
    {
        $base = rtrim((string) \site_url(), '/');
        if ($url === $base || str_starts_with($url, $base . '/')) {
            $url = rtrim(self::home(), '/') . (substr($url, strlen($base)) ?: '/');
        }

        return $url === '' ? '#' : $url;
    }

    public static function money(float $amount, string $currency): string
    {
        $number = number_format($amount, in_array($currency, self::WHOLE, true) ? 0 : 2);

        return isset(self::SYMBOLS[$currency]) ? self::SYMBOLS[$currency] . $number : $currency . ' ' . $number;
    }

    /** @return array{src: string, alt: string}|null */
    public static function image(?string $url, string $alt): ?array
    {
        $url = self::local(str_replace('{SITE_URL}', (string) \site_url(), (string) $url));

        return $url === '#' ? null : ['src' => $url, 'alt' => $alt];
    }

    public static function date(mixed $value): string
    {
        try {
            return $value ? Carbon::parse($value)->locale(app()->getLocale())->isoFormat('LL') : '';
        } catch (\Throwable) {
            return '';
        }
    }

    public static function plain(string $html): string
    {
        $text = html_entity_decode(strip_tags((string) preg_replace('/<(br|\/p|\/h\d|\/li)[^>]*>/i', '$0 ', $html)), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }

    /** @return array<int, array<string, mixed>> categories with visible content in them or below them */
    private function used(string $type): array
    {
        $filled = array_merge([], ...array_column($type === 'product' ? $this->products() : $this->posts(), 'categories'));

        return $this->cache['used-' . $type] ??= array_values(array_filter(
            $this->categories->list($type),
            fn (array $c) => array_intersect($this->withChildren($c['id'], $type), $filled) !== []
        ));
    }

    /** @return array<int, int> */
    private function withChildren(int $categoryId, string $type): array
    {
        $rows = $this->cache['tree-' . $type] ??= $this->categories->list($type);
        $ids = [$categoryId];
        for ($i = 0; $i < count($ids) && $i < 500; $i++) {
            foreach ($rows as $row) {
                if ($row['parent_id'] === $ids[$i] && !in_array($row['id'], $ids, true)) {
                    $ids[] = $row['id'];
                }
            }
        }

        return $ids;
    }

    private static function categoryUrl(int $id): string
    {
        return self::local((string) app()->category_manager->link($id));
    }
}
