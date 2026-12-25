<?php

namespace FlareWeber\Compiler;

use DOMDocument;
use DOMElement;
use FlareWeber\Admin\FreeLayouts;
use FlareWeber\Admin\InstallSettings;
use FlareWeber\Builder\PageStore;
use FlareWeber\Builder\Theme;
use FlareWeber\Models\Site;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/**
 * Turns the running Microweber site into a static bundle for the Worker:
 * crawls the frontend over loopback HTTP, cleans and rewrites every page,
 * bundles assets, adds 404/thank-you/sitemap/robots, and emits the product
 * seed. Output layout follows contract D.
 */
class SiteCompiler
{
    public const SHIM_PATH = '/fw/store.js';

    public const JQUERY_PATH = '/fw/vendor/jquery.min.js';

    private readonly HtmlCompiler $html;

    private readonly FrontendRuntime $runtime;

    public function __construct(
        private readonly ProductExtractor $products,
        private readonly SeedGenerator $seeds,
        private readonly SitemapGenerator $sitemaps = new SitemapGenerator(),
        private readonly SearchIndex $search = new SearchIndex(),
        private readonly ContentMap $contentMap = new ContentMap()
    ) {
        $this->runtime = new FrontendRuntime(base_path());
        $this->html = new HtmlCompiler($this->runtime);
    }

    public function compile(Site $site, bool $mediaViaR2 = false): CompiledSite
    {
        $buildPath = rtrim((string) config('flareweber.worker.build_path'), '/');
        $directory = $buildPath . '/' . $site->id . '/' . Str::uuid();
        $assetsDir = $directory . '/worker/assets';
        File::ensureDirectoryExists($assetsDir);
        File::ensureDirectoryExists($directory . '/worker/data');

        $ctx = UrlContext::fromBaseUrl((string) config('app.url'), $this->publicUrl($site), $mediaViaR2);
        $rewriter = new UrlRewriter($ctx);
        $maxPages = max(1, (int) config('flareweber.compiler.max_pages', 2000));
        $loopback = new LoopbackRenderer($ctx);
        $inProcess = new InProcessRenderer($ctx);

        $crawler = new Crawler(
            $loopback,
            $inProcess,
            $ctx,
            $this->html,
            $rewriter,
            $maxPages
        );
        if (PageStore::active()) {
            Theme::install();
        }
        FreeLayouts::apply();
        $crawl = $crawler->crawl();
        $rewriter->setAliases($crawl->aliases);

        $features = $site->features();
        $products = $features['ecommerce'] ? $this->products->products($ctx) : [];
        $hasStoreScript = $this->installStoreScript($features, $assetsDir);
        $storeSettings = $features + ['currency' => InstallSettings::currency()];

        $placeholder = !isset($crawl->pages['/']);
        $systemPages = new SystemPages($this->html);

        $docs = $crawl->pages;
        if ($placeholder) {
            $docs['/'] = $systemPages->placeholder($site);
        }

        $generated = $systemPages->build($crawl, $site, $features);
        $docs = $generated + $docs;

        $contentMap = $this->contentMap->build($ctx, $products);
        $metadata = new PageMetadata((string) $site->name, $ctx->host, $ctx->publicUrl);

        if ($features['search']) {
            File::ensureDirectoryExists($assetsDir . '/fw');
            File::put($assetsDir . SearchIndex::PATH, (string) json_encode(
                $this->search->build($crawl->pages, $contentMap),
                JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE
            ));
        }

        $missingVendor = [];
        $jquery = $this->installJquery($assetsDir, $missingVendor);
        $runtime = $this->runtime->script();
        if ($runtime !== null) {
            File::ensureDirectoryExists($assetsDir . '/fw/vendor');
            File::put($assetsDir . FrontendRuntime::PATH, $runtime);
        }

        foreach ($docs as $path => $doc) {
            $rewriter->rewriteDocument($doc, $path);
            $metadata->apply($doc, $path, $contentMap[$path] ?? null);
            // Injected after rewriting: the tag is already root-relative and
            // must not be treated as a page asset to resolve on disk.
            $needsJquery = $crawl->coreStripped[$path] ?? $crawl->coreStripped['/'] ?? false;
            if ($needsJquery) {
                // Each goes in front, so jQuery ends up first.
                if ($runtime !== null) {
                    $this->html->injectVendorScript($doc, FrontendRuntime::PATH);
                }
                if ($jquery !== null) {
                    $this->html->injectVendorScript($doc, $jquery);
                }
            }
            if ($hasStoreScript) {
                $isProduct = $features['ecommerce'] && ($contentMap[$path]['type'] ?? '') === 'product';
                $this->html->injectScripts(
                    $doc,
                    '<script>window.FW_FEATURES=' . json_encode($storeSettings + ['product' => $isProduct]) . ';</script>'
                    . '<script src="' . self::SHIM_PATH . '" defer></script>'
                );
            }
        }

        $fetcher = $crawl->renderer === 'loopback' ? $loopback : $inProcess;
        $fetch = fn (string $path) => $fetcher->fetch($path);
        $collector = new AssetCollector($ctx, $rewriter, $this->assetRoots(), $assetsDir, $fetch);
        $collector->collect($rewriter->assets(), $rewriter->mentionedAssets());
        $missing = $this->dropMissingSyntheticLinks($docs, $collector->missing());
        $renames = $collector->renames();

        foreach ($docs as $path => $doc) {
            $file = $path === '/404' ? '404.html' : PagePath::file($path);
            $target = $assetsDir . '/' . $file;
            File::ensureDirectoryExists(dirname($target));
            File::put($target, $this->applyRenames(HtmlDocument::serialize($doc), $renames));
        }

        if ($renames !== []) {
            foreach ($collector->copied() as $path => $file) {
                if (str_ends_with($path, '.css')) {
                    File::put($file, $this->applyRenames((string) file_get_contents($file), $renames));
                }
            }
        }

        $routes = array_keys($crawl->pages);
        if ($placeholder) {
            $routes = ['/'];
        }

        $now = now();
        File::put($assetsDir . '/sitemap.xml', $this->sitemaps->sitemap($routes, $ctx, $now->toDateString()));
        File::put($assetsDir . '/robots.txt', $this->sitemaps->robots($ctx));

        $this->writeSeed($site, $directory, $products, $now->toIso8601String());

        $active = array_values(array_filter($products, fn (array $p) => $p['is_active']));
        $invalidPrices = array_values(array_map(
            fn (array $p) => $p['id'],
            array_filter($active, fn (array $p) => (int) $p['price_cents'] <= 0)
        ));

        $manifest = [
            'site_id' => $site->id,
            'site_name' => $site->name,
            'domain' => $site->domain,
            'public_url' => $ctx->publicUrl,
            'compiled_at' => $now->toIso8601String(),
            'features' => $features + ['media' => $site->requiresR2(), 'media_via_r2' => $mediaViaR2],
            'routes' => $routes,
            'files' => ['index.html', '404.html', 'thank-you/index.html', 'sitemap.xml', 'robots.txt'],
            'redirects' => Redirects::file($site->redirects(), array_keys($docs)),
            'placeholder' => $placeholder,
            'renderer' => $crawl->renderer,
            'truncated' => $crawl->truncated,
            'product_count' => count($products),
            'active_product_count' => count($active),
            'invalid_price_product_ids' => $invalidPrices,
            'asset_count' => count($collector->copied()),
            'dynamic_asset_count' => count($renames),
            'missing_assets' => $missing,
            'missing_css_assets' => $collector->missingInCss(),
            'missing_vendor' => $missingVendor,
            'broken_links' => array_values(array_filter(
                $crawl->broken,
                fn (array $link) => !isset($generated[PagePath::normalize($link['to'])])
            )),
            'log' => $crawl->log,
        ];

        File::put($directory . '/manifest.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

        $hash = hash('sha256', json_encode($manifest) . $this->contentHash($assetsDir));

        return new CompiledSite($directory, substr($hash, 0, 16), $manifest);
    }

    /**
     * Tags the cleaner synthesized from mw.require() calls are optional:
     * drop them when the file is not on disk instead of failing
     * the publish. Returns the remaining (real) missing assets.
     *
     * @param array<string, DOMDocument> $docs
     * @param array<int, string> $missing
     * @return array<int, string>
     */
    private function dropMissingSyntheticLinks(array $docs, array $missing): array
    {
        $missingSet = array_fill_keys($missing, true);
        $forgiven = [];

        foreach ($docs as $doc) {
            foreach (iterator_to_array(HtmlDocument::xpath($doc)->query('//*[@data-fw-synth]') ?: []) as $link) {
                if (!$link instanceof DOMElement) {
                    continue;
                }
                $path = PagePath::normalize((string) (parse_url($link->getAttribute($link->tagName === 'link' ? 'href' : 'src'), PHP_URL_PATH) ?: ''));
                if (isset($missingSet[$path])) {
                    $forgiven[$path] = true;
                    HtmlDocument::remove($link);
                } else {
                    $link->removeAttribute('data-fw-synth');
                }
            }
        }

        return array_values(array_filter($missing, fn (string $p) => !isset($forgiven[$p])));
    }

    /**
     * Dynamically fetched assets live under /fw/assets; point every
     * reference to the original (dynamic) URL at the bundled copy.
     *
     * @param array<string, string> $renames
     */
    private function applyRenames(string $content, array $renames): string
    {
        if ($renames === []) {
            return $content;
        }

        // Scripts hold the same URLs with JSON-escaped slashes.
        foreach ($renames as $from => $to) {
            $renames[str_replace('/', '\/', $from)] = str_replace('/', '\/', $to);
        }

        return str_replace(array_keys($renames), array_values($renames), $content);
    }

    /**
     * @param array<int, array<string, mixed>> $products
     */
    private function writeSeed(Site $site, string $directory, array $products, string $publishedAt): void
    {
        $schema = rtrim((string) config('flareweber.worker.template_path'), '/') . '/schema.sql';
        if (is_file($schema)) {
            File::copy($schema, $directory . '/worker/schema.sql');
        }

        $seedSql = $this->seeds->generate($products, [
            'site_name' => (string) $site->name,
            'site_domain' => (string) ($site->domain ?? ''),
            'published_at' => $publishedAt,
        ], (bool) ($site->settings['sync_inventory'] ?? true));

        File::put($directory . '/seed.sql', $seedSql);
        File::put($directory . '/worker/data/products.json', json_encode($products, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
    }

    /**
     * Join resources/js/store/*.js into /fw/store.js. Returns false when no
     * feature needs it.
     *
     * @param array{ecommerce: bool, forms: bool, accounts: bool, search: bool} $features
     */
    private function installStoreScript(array $features, string $assetsDir): bool
    {
        if (!in_array(true, $features, true)) {
            return false;
        }

        $sources = glob(dirname(__DIR__, 2) . '/resources/js/store/*.js') ?: [];
        if ($sources === []) {
            throw new \RuntimeException('The storefront scripts are missing from the FlareWeber module.');
        }
        sort($sources, SORT_STRING);

        File::ensureDirectoryExists($assetsDir . '/fw');
        File::put($assetsDir . self::SHIM_PATH, implode("\n;\n", array_map(fn (string $f) => File::get($f), $sources)));

        return true;
    }

    /**
     * Microweber ships jQuery inside its apijs_combined bundle, which the
     * cleaner removes; templates still expect window.$. Copy the jQuery
     * build Microweber bundles to /fw/vendor/jquery.min.js and return that
     * path, or null (recording the gap) when no copy is on disk.
     *
     * @param array<int, string> $missingVendor
     */
    private function installJquery(string $assetsDir, array &$missingVendor): ?string
    {
        $candidates = [
            'userfiles/modules/microweber/components/jquery/jquery.min.js',
            'userfiles/modules/microweber/components/jquery/jquery-3.3.1.min.js',
            'userfiles/modules/microweber/components/jquery/jquery-3.1.0.min.js',
            'userfiles/modules/microweber/js/jquery-1.10.2.min.js',
        ];

        foreach ($candidates as $relative) {
            $source = base_path($relative);
            if (is_file($source)) {
                File::ensureDirectoryExists($assetsDir . '/fw/vendor');
                File::copy($source, $assetsDir . self::JQUERY_PATH);

                return self::JQUERY_PATH;
            }
        }

        $missingVendor[] = 'jquery';

        return null;
    }

    /**
     * Directories a root-relative asset URL may resolve under. Microweber
     * keeps userfiles at the app root; some installs serve from public/.
     *
     * @return array<int, string>
     */
    private function assetRoots(): array
    {
        $roots = [];
        foreach ([public_path(), base_path()] as $root) {
            if (is_dir($root)) {
                $roots[] = rtrim($root, '/');
            }
        }

        return array_values(array_unique($roots));
    }

    private function publicUrl(Site $site): ?string
    {
        if (method_exists($site, 'liveUrl')) {
            $url = $site->liveUrl();

            return is_string($url) && $url !== '' ? $url : null;
        }

        return $site->domain ? 'https://' . $site->domain : null;
    }

    private function contentHash(string $assetsDir): string
    {
        $hash = hash_init('sha256');
        $files = File::allFiles($assetsDir);
        usort($files, fn ($a, $b) => strcmp($a->getPathname(), $b->getPathname()));

        foreach ($files as $file) {
            hash_update($hash, $file->getRelativePathname());
            hash_update_file($hash, $file->getPathname());
        }

        return hash_final($hash);
    }
}
