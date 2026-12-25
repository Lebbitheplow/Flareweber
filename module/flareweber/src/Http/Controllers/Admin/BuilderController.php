<?php

namespace FlareWeber\Http\Controllers\Admin;

use FlareWeber\Admin\ContentRepository;
use FlareWeber\Admin\InstallSettings;
use FlareWeber\Admin\ListingPages;
use FlareWeber\Admin\MenuRepository;
use FlareWeber\Builder\Design;
use FlareWeber\Builder\Library;
use FlareWeber\Builder\PageDocument;
use FlareWeber\Builder\PageStore;
use FlareWeber\Builder\PhotoSearch;
use FlareWeber\Builder\SiteContent;
use FlareWeber\Builder\StarterSites;
use FlareWeber\Builder\Theme;
use FlareWeber\Models\Site;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** The page builder: what it can offer, page documents, the design and photos. */
class BuilderController extends ApiController
{
    private const MAX_JSON_BYTES = 2097152;

    public function __construct(
        private readonly Library $library,
        private readonly Design $design,
        private readonly PageStore $pages
    ) {
    }

    /** Everything the editor needs once; the page itself comes from show(). */
    public function library(SiteContent $site): JsonResponse
    {
        Theme::install();
        $fonts = $this->library->json('fonts');

        return response()->json([
            'base' => $this->library->url(),
            'css' => Theme::stylesheet(),
            'sections' => array_values($this->library->sections()),
            'chrome' => ['header' => $this->library->chrome('header'), 'footer' => $this->library->chrome('footer')],
            'pages' => $this->library->templates('pages'),
            'palettes' => $this->library->json('palettes'),
            'fonts' => $fonts,
            'photos' => $this->library->json('photos'),
            'samples' => $this->library->withPhotos($this->library->json('samples')),
            'home' => SiteContent::home(),
        ] + $this->live($site));
    }

    /** Starter sites. Separate from library() because only the gallery shows them. */
    public function templates(StarterSites $starters): JsonResponse
    {
        return response()->json([
            'templates' => array_map(
                fn (array $template) => ['design' => $this->design->clean($template['design'])] + $template,
                $this->library->templates('templates')
            ),
            'own_pages' => $starters->ownPages(),
        ]);
    }

    public function show(int $id, ContentRepository $content, SiteContent $site): JsonResponse
    {
        $page = $content->find('page', $id);
        if ($page === null) {
            return $this->notFound();
        }
        $kind = $this->pages->kind($id);

        return response()->json([
            'page' => $content->present($page) + ['description' => (string) $page->description],
            'kind' => $kind,
            'saved' => $this->pages->find($id) !== null,
            'doc' => $this->pages->document($id),
            'listing' => $kind === 'page' ? null : $site->listing($kind === 'shop' ? 'product' : 'post'),
        ] + $this->live($site));
    }

    public function update(Request $request, int $id, ContentRepository $content, PageDocument $documents): JsonResponse
    {
        if ($content->find('page', $id) === null) {
            return $this->notFound();
        }
        $data = $this->validated($request, ['doc' => 'required|array', 'doc.sections' => 'present|array|max:' . PageDocument::MAX_SECTIONS]);
        if (strlen((string) json_encode($data['doc'])) > self::MAX_JSON_BYTES) {
            return $this->invalid('doc', 'This page is too large to save. Remove a few sections.');
        }

        try {
            $doc = $this->pages->save($id, $data['doc']);
        } catch (\Throwable $e) {
            return $this->failed($e, 'save_failed');
        }
        if ($documents->hasForm($doc)) {
            $this->turnFormsOn();
        }

        return response()->json(['doc' => $doc]);
    }

    /** A new page, empty or from a page template, with a link in the main menu. */
    public function store(Request $request, ContentRepository $content, ListingPages $listings, MenuRepository $menus): JsonResponse
    {
        $data = $this->validated($request, [
            'title' => 'required|string|max:255',
            'template' => 'nullable|string|max:80',
            'in_menu' => 'sometimes|boolean',
        ]);
        $template = empty($data['template']) ? null : $this->library->find('pages', $data['template']);
        if (!empty($data['template']) && $template === null) {
            return $this->invalid('template', 'That page template does not exist.');
        }

        try {
            $kind = ['shop' => 'product', 'blog' => 'post'][$template['kind'] ?? ''] ?? null;
            if ($kind !== null && $listings->find($kind) !== null) {
                return $this->invalid('template', $kind === 'product' ? 'Your site already has a shop page.' : 'Your site already has a blog page.');
            }
            $id = $kind !== null ? $listings->findOrCreate($kind) : $content->create('page', trim($data['title']));
            DB::table('content')->where('id', $id)->update(['layout_file' => $kind === null ? 'index.php' : ($kind === 'product' ? 'layouts/shop.php' : 'layouts/blog.php')]);
            $doc = $this->pages->save($id, StarterSites::named(['sections' => $template['sections'] ?? []], SiteContent::name()));
            if ($kind === null && ($data['in_menu'] ?? true)) {
                $menu = array_column($menus->all(), 'id', 'name')['header_menu'] ?? null;
                if ($menu !== null) {
                    $menus->add($menu, ['content_id' => $id]);
                }
            }
            if (app(PageDocument::class)->hasForm($doc)) {
                $this->turnFormsOn();
            }
        } catch (\Throwable $e) {
            return $this->failed($e, 'create_failed');
        }

        return response()->json($content->present($content->find('page', $id)), 201);
    }

    public function design(Request $request): JsonResponse
    {
        $data = $this->validated($request, ['design' => 'required|array', 'name' => 'sometimes|string|max:120']);
        if (strlen((string) json_encode($data['design'])) > 100000) {
            return $this->invalid('design', 'This design cannot be saved.');
        }
        if (trim($data['name'] ?? '') !== '') {
            app()->option_manager->save(['option_key' => 'website_title', 'option_group' => 'website', 'option_value' => trim($data['name'])]);
        }

        return response()->json(['design' => $this->design->save($data['design']), 'name' => SiteContent::name()]);
    }

    public function apply(Request $request, StarterSites $starters): JsonResponse
    {
        $data = $this->validated($request, [
            'template' => 'required|string|max:80',
            'name' => 'nullable|string|max:120',
            'palette' => 'nullable|string|max:80',
            'design_only' => 'sometimes|boolean',
        ]);

        try {
            $result = $starters->apply($data['template'], array_filter($data, fn ($value) => $value !== null));
        } catch (\InvalidArgumentException $e) {
            return $this->invalid('template', $e->getMessage());
        } catch (\Throwable $e) {
            return $this->failed($e, 'apply_failed');
        }
        $this->turnFormsOn();

        return response()->json($result);
    }

    /** Use the builder's own theme from now on. */
    public function activate(): JsonResponse
    {
        try {
            Theme::install();
            InstallSettings::setTemplate(Theme::NAME);
        } catch (\Throwable $e) {
            return $this->failed($e, 'activate_failed');
        }

        return response()->json(['active' => PageStore::active()]);
    }

    public function searchPhotos(Request $request, PhotoSearch $photos): JsonResponse
    {
        $data = $this->validated($request, ['q' => 'required|string|min:2|max:100', 'page' => 'sometimes|integer|min:1|max:10']);

        try {
            return response()->json($photos->search($data['q'], (int) ($data['page'] ?? 1)));
        } catch (\Illuminate\Http\Client\ConnectionException) {
            return response()->json(['error' => 'offline', 'message' => 'The photo search needs an internet connection.'], 503);
        } catch (\Throwable $e) {
            return $this->failed($e, 'search_failed', 502);
        }
    }

    public function importPhoto(Request $request, PhotoSearch $photos): JsonResponse
    {
        $data = $this->validated($request, ['found' => 'required_without:bundled|string|max:60', 'bundled' => 'required_without:found|string|max:80']);

        try {
            return response()->json(isset($data['found']) ? $photos->importFound($data['found']) : $photos->importBundled($data['bundled']), 201);
        } catch (\InvalidArgumentException $e) {
            return $this->invalid('photo', $e->getMessage());
        } catch (\Illuminate\Http\Client\ConnectionException) {
            return response()->json(['error' => 'offline', 'message' => 'Downloading this photo needs an internet connection.'], 503);
        } catch (\Throwable $e) {
            return $this->failed($e, 'import_failed', 502);
        }
    }

    /** @return array<string, mixed> what changes while people work: pages, menus, products */
    private function live(SiteContent $site): array
    {
        return [
            'links' => $site->links(),
            'menus' => ['header' => $site->menu('header_menu'), 'footer' => $site->menu('footer_menu')],
            'feeds' => $site->feeds(),
            'design' => $this->design->get(),
            'name' => SiteContent::name(),
            'active' => PageStore::active(),
        ];
    }

    /** Sites only receive messages when their forms are on, and a page with a form needs that. */
    private function turnFormsOn(): void
    {
        foreach (Site::query()->get() as $row) {
            if (!($row->settings['forms'] ?? false)) {
                $row->forceFill(['settings' => ['forms' => true] + ($row->settings ?? [])])->save();
            }
        }
    }
}
