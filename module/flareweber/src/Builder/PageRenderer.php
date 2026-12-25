<?php

namespace FlareWeber\Builder;

use FlareWeber\Admin\ContentImages;
use FlareWeber\Admin\InstallSettings;
use FlareWeber\Admin\ProductRepository;
use Illuminate\Support\Facades\DB;

/** Complete pages of the FlareWeber theme. The theme's files only call this. */
class PageRenderer
{
    public function __construct(
        private readonly Library $library,
        private readonly Design $design,
        private readonly PageStore $pages,
        private readonly SiteContent $site,
        private readonly ContentImages $images
    ) {
    }

    /** The page Microweber is showing right now. */
    public function current(): string
    {
        $id = (int) (\content_id() ?: \page_id());
        $row = $id > 0 ? DB::table('content')->where('id', $id)->first() : null;
        if ($row === null) {
            return $this->notFound();
        }
        if ($row->content_type === 'product') {
            return $this->layout($this->product($row), $id, $this->productData($row));
        }
        if ($row->content_type !== 'page') {
            return $this->layout($this->post($row), $id);
        }

        return $this->layout($this->sections($this->pages->document($id), $id), $id);
    }

    public function notFound(): string
    {
        return $this->layout('<section class="s" id="not-found" data-tone="base" data-space="l" data-pattern="none"><div class="s-in"><div class="s-stack -center">'
            . '<h1 class="s-h1">Page not found</h1><p class="s-lead">The page you were looking for does not exist or has moved.</p>'
            . '<div class="s-btns"><a class="s-btn" href="' . Template::esc(SiteContent::home()) . '">Back to the home page</a></div></div></div></section>', 0);
    }

    /** @param array<string, mixed> $doc */
    public function sections(array $doc, int $pageId): string
    {
        $known = $this->library->sections();
        $kind = $this->pages->kind($pageId);
        $data = $this->site->feeds();
        if ($kind !== 'page') {
            $data['listing'] = $this->site->listing($kind === 'shop' ? 'product' : 'post', (int) request()->query('page', '1'), (int) \category_id());
        }

        $template = $this->template($data);
        $html = '';
        foreach ($doc['sections'] as $item) {
            $section = $known[$item['type']];
            if (empty($item['style']['hidden']) && ($section['only'] ?? $kind) === $kind) {
                $html .= $template->section($section, $item, !str_contains($html, '<h1'));
            }
        }

        return $html;
    }

    private function product(object $row): string
    {
        $id = (int) $row->id;
        $repository = app(ProductRepository::class);
        $product = $repository->find($id);
        $list = array_column($this->site->products(), null, 'id');
        $own = $list[$id] ?? ['price' => '', 'was' => '', 'soldOut' => false, 'categories' => []];
        if (!isset($list[$id]) && $product !== null) {
            $own['price'] = SiteContent::money((float) $repository->present($product)['price'], InstallSettings::currency());
        }
        $related = array_filter($list, fn (array $p) => $p['id'] !== $id && array_intersect($p['categories'], $own['categories']) !== []);
        if ($related === []) {
            $related = array_filter($list, fn (array $p) => $p['id'] !== $id);
        }

        return $this->template()->render($this->library->chrome('product'), [
            'id' => $id,
            'title' => (string) $row->title,
            'price' => $own['price'],
            'was' => $own['was'],
            'soldOut' => $own['soldOut'],
            'summary' => (string) $row->description,
            'body' => $this->body((string) $row->content_body),
            'photos' => array_map(fn (array $image) => ['image' => SiteContent::image($image['url'], (string) $row->title)], $this->images->list($id)),
            'shop' => $this->site->listingPage('product'),
            'category' => $this->site->firstCategory($id),
            'related' => $related === [] ? null : ['products' => array_slice(array_values($related), 0, 4)],
            'buttons' => false,
        ]);
    }

    private function post(object $row): string
    {
        $id = (int) $row->id;
        $list = array_column($this->site->posts(), null, 'id');
        unset($list[$id]);

        return $this->template()->render($this->library->chrome('post'), [
            'title' => (string) $row->title,
            'summary' => (string) $row->description,
            'date' => SiteContent::date($row->created_at),
            'image' => SiteContent::image($this->images->list($id)[0]['url'] ?? null, (string) $row->title),
            'body' => $this->body((string) ($row->content ?: $row->content_body)),
            'blog' => $this->site->listingPage('post'),
            'category' => $this->site->firstCategory($id),
            'related' => $list === [] ? null : ['posts' => array_slice(array_values($list), 0, 3)],
        ]);
    }

    /** Written in the admin's own text editor, or by hand in Microweber. */
    private function body(string $html): string
    {
        $html = str_replace('{SITE_URL}', (string) \site_url(), $html);

        return trim(strip_tags($html, '<img><iframe><video><audio>')) === '' ? '' : $html;
    }

    /** @param array<string, mixed> $structured JSON-LD about the page */
    private function layout(string $main, int $contentId, array $structured = []): string
    {
        $design = $this->design->get();
        $address = SiteContent::local((string) request()->getUri());
        $lang = Template::esc(str_replace('_', '-', app()->getLocale()));
        $favicon = (string) app()->option_manager->get('favicon_image', 'website');
        $title = Template::esc($this->title($contentId));
        $description = Template::esc($this->description($contentId, $main));
        $image = preg_match('/<img[^>]*\ssrc="([^"]+)"/', $main, $first) === 1 ? $first[1] : '';

        return '<!doctype html><html lang="' . $lang . '"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
            . '<title>' . $title . '</title><meta name="description" content="' . $description . '"><meta name="keywords" content="{content_meta_keywords}">'
            . '<meta property="og:title" content="' . $title . '"><meta property="og:type" content="{og_type}"><meta property="og:url" content="{content_url}">'
            . '<meta property="og:image" content="' . $image . '"><meta property="og:description" content="' . $description . '"><meta property="og:site_name" content="' . Template::esc(SiteContent::name()) . '">'
            . '<meta name="theme-color" content="' . Template::esc($design['colors'][$design['header']['tone'] === 'brand' ? 'brand' : ($design['header']['tone'] === 'dark' ? 'dark' : 'bg')]) . '">'
            . ($favicon !== '' ? '<link rel="icon" href="' . Template::esc(SiteContent::local(str_replace('{SITE_URL}', (string) \site_url(), $favicon))) . '">' : '')
            . '<style>' . $this->design->fontFaces($design) . $this->design->css($design) . '</style>'
            . '<link rel="stylesheet" href="' . Template::esc(Theme::stylesheet()) . '">'
            . ($structured === [] ? '' : '<script type="application/ld+json">' . json_encode($structured, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) . '</script>')
            . '</head><body class="fw-body"><div class="fw-site" data-buttons="' . $design['buttons'] . '"><a class="s-skip" href="#main">Skip to content</a>'
            . $this->header($design, (string) parse_url($address, PHP_URL_PATH))
            . '<main id="main">' . $main . '</main>'
            . $this->footer($design)
            . '</div></body></html>';
    }

    /** What the browser tab and search results show: the SEO title when there is one, else page and site name. */
    private function title(int $contentId): string
    {
        $row = $contentId > 0 ? DB::table('content')->where('id', $contentId)->first(['title', 'content_type', 'content_meta_title', 'is_home']) : null;
        // On a product or post this is the category it is in, not one that is being looked at.
        $category = ($row->content_type ?? '') === 'page' ? (int) \category_id() : 0;
        $own = $category > 0 ? DB::table('categories')->where('id', $category)->first(['title', 'category_meta_title']) : null;
        $seo = trim((string) ($own !== null ? $own->category_meta_title : ($row->content_meta_title ?? '')));
        if ($seo !== '') {
            return $seo;
        }

        return self::titled((string) ($own->title ?? $row->title ?? 'Page not found'), SiteContent::name(), $own === null && !empty($row->is_home));
    }

    /** The description somebody wrote, or else the first real sentence on the page. */
    private function description(int $contentId, string $main): string
    {
        $row = $contentId > 0 ? DB::table('content')->where('id', $contentId)->first(['content_type', 'description']) : null;
        $category = ($row->content_type ?? '') === 'page' ? (int) \category_id() : 0;
        $own = $category > 0 ? DB::table('categories')->where('id', $category)->value('description') : ($row->description ?? '');

        return self::plain((string) $own) ?: self::firstText($main);
    }

    public static function firstText(string $html): string
    {
        preg_match_all('#<p\b[^>]*>(.*?)</p>#s', $html, $paragraphs);
        foreach ($paragraphs[1] as $paragraph) {
            $text = self::plain($paragraph);
            if (mb_strlen($text) >= 40) {
                return mb_strlen($text) <= 160 ? $text : rtrim((string) preg_replace('/\s+\S*$/u', '', mb_substr($text, 0, 157)), ' ,;:') . '...';
            }
        }

        return '';
    }

    private static function plain(string $html): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
    }

    public static function titled(string $page, string $site, bool $home): string
    {
        return $home || $page === $site ? $site : ($site === '' ? $page : $page . ' | ' . $site);
    }

    /** @param array<string, mixed> $design */
    private function header(array $design, string $current): string
    {
        return $this->template()->render($this->library->chrome('header'), self::headerData($design, SiteContent::name(), $this->site->menu('header_menu', $current)));
    }

    /** @param array<string, mixed> $design */
    private function footer(array $design): string
    {
        $menu = $this->site->menu('footer_menu') ?: $this->site->menu('header_menu');

        return $this->template()->render($this->library->chrome('footer'), self::footerData($design, SiteContent::name(), $menu));
    }

    /**
     * @param array<string, mixed> $design
     * @param array<int, array<string, mixed>> $menu
     * @return array<string, mixed>
     */
    public static function headerData(array $design, string $name, array $menu): array
    {
        return $design['header'] + ['logo' => $design['logo'], 'name' => $name, 'home' => SiteContent::home(), 'menu' => $menu];
    }

    /**
     * @param array<string, mixed> $design
     * @param array<int, array<string, mixed>> $menu
     * @return array<string, mixed>
     */
    public static function footerData(array $design, string $name, array $menu): array
    {
        $footer = $design['footer'];

        return [
            'social' => $footer['social'] === [] ? null : ['list' => $footer['social']],
            'contact' => $footer['contact'] === [] ? null : ['list' => $footer['contact']],
            'copyright' => $footer['copyright'] !== '' ? $footer['copyright'] : '© ' . date('Y') . ' ' . $name,
        ] + $footer + ['logo' => $design['logo'], 'name' => $name, 'home' => SiteContent::home(), 'menu' => $menu];
    }

    /** @return array<string, mixed> */
    private function productData(object $row): array
    {
        $product = app(ProductRepository::class)->find((int) $row->id);
        if ($product === null) {
            return [];
        }
        $data = app(ProductRepository::class)->present($product);
        $photos = array_column($this->images->list((int) $row->id), 'url');

        return array_filter([
            '@context' => 'https://schema.org',
            '@type' => 'Product',
            'name' => (string) $row->title,
            'description' => SiteContent::plain((string) ($row->description ?: $row->content_body)),
            'image' => $photos,
            'sku' => $data['sku'],
            'offers' => [
                '@type' => 'Offer',
                'price' => number_format((float) $data['price'], 2, '.', ''),
                'priceCurrency' => $data['currency'],
                'availability' => 'https://schema.org/' . ($data['qty'] !== null && $data['qty'] <= 0 ? 'OutOfStock' : 'InStock'),
                'url' => (string) $data['url'],
            ],
        ]);
    }

    /** @param array<string, mixed> $data */
    private function template(array $data = []): Template
    {
        return new Template($this->library->json('icons'), $this->site->links(), $data);
    }
}
