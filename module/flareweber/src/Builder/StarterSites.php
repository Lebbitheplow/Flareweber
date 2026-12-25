<?php

namespace FlareWeber\Builder;

use FlareWeber\Admin\ContentEditor;
use FlareWeber\Admin\ContentRepository;
use FlareWeber\Admin\InstallSettings;
use FlareWeber\Admin\ListingPages;
use FlareWeber\Admin\MenuRepository;
use FlareWeber\Admin\StarterContent;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Turns a starter site into real pages, menus and a design. Pages somebody
 * has worked on are never deleted: they are hidden and can be shown again
 * from the page list.
 */
class StarterSites
{
    /** Which pages the last starter site made, to replace them while they are unchanged. */
    private const APPLIED = 'starter_pages';

    /** Instead of a starter site: one page with nothing on it. */
    public const EMPTY = 'empty';

    public function __construct(
        private readonly Library $library,
        private readonly Design $design,
        private readonly PageStore $pages,
        private readonly ContentRepository $content,
        private readonly ContentEditor $editor,
        private readonly ListingPages $listings,
        private readonly MenuRepository $menus
    ) {
    }

    /**
     * @param array{name?: string, palette?: string, design_only?: bool} $options
     * @return array{home: int|null, created: int, hidden: int}
     */
    public function apply(string $id, array $options = []): array
    {
        $template = $id === self::EMPTY ? $this->blank() : $this->library->find('templates', $id) ?? throw new InvalidArgumentException('That starter site does not exist.');
        Theme::install();

        // All or nothing: half a starter site would leave people without their own pages too.
        $result = DB::transaction(function () use ($template, $options) {
            $name = trim((string) ($options['name'] ?? ''));
            if ($name !== '') {
                app()->option_manager->save(['option_key' => 'website_title', 'option_group' => 'website', 'option_value' => $name]);
            }
            $this->design->save($this->look($template, (string) ($options['palette'] ?? '')));
            InstallSettings::setTemplate(Theme::NAME);

            return empty($options['design_only']) ? $this->replacePages(self::named($template, SiteContent::name())) : ['home' => null, 'created' => 0, 'hidden' => 0];
        });
        $this->editor->clearCache();

        return $result;
    }

    /**
     * @param array<string, mixed> $template
     * @return array{home: int, created: int, hidden: int}
     */
    private function replacePages(array $template): array
    {
        StarterContent::trash();
        $hidden = $this->makeRoom();
        $created = $this->createPages($template);
        $this->fillMenus($template, $created);
        $this->remember(array_values($created));

        return ['home' => $created[$template['pages'][0]['slug']], 'created' => count($created), 'hidden' => $hidden];
    }

    /** @return array<string, mixed> */
    private function blank(): array
    {
        return ['design' => $this->design->get(), 'pages' => [['slug' => 'home', 'title' => 'Home', 'sections' => []]]];
    }

    /** How many visible pages somebody made or changed, which new pages would push aside. */
    public function ownPages(): int
    {
        if (StarterContent::untouched()) {
            return 0;
        }

        return $this->live()->where('is_active', 1)->whereNotIn('id', $this->listingPages() ?: [0])->get(['id', 'updated_at'])
            ->reject(fn (object $row) => ($this->applied()[$row->id] ?? null) === $row->updated_at)->count();
    }

    private function live(): Builder
    {
        return DB::table('content')->where('content_type', 'page')->where(fn ($q) => $q->whereNull('is_deleted')->orWhere('is_deleted', 0));
    }

    /** @return array<int, string> page id => when the last starter site wrote it */
    private function applied(): array
    {
        $applied = json_decode((string) app()->option_manager->get(self::APPLIED, 'flareweber'), true);

        return is_array($applied) ? $applied : [];
    }

    /** An overview page stays: products, posts and categories hang on it. @return array<int, int> */
    private function listingPages(): array
    {
        return array_values(array_filter([$this->listings->find('product'), $this->listings->find('post')]));
    }

    /**
     * Put the name of the site where a template says {name}.
     *
     * @template T of array
     * @param T $data
     * @return T
     */
    public static function named(array $data, string $name): array
    {
        array_walk_recursive($data, function (mixed &$value) use ($name) {
            if (is_string($value)) {
                $value = str_replace('{name}', $name, $value);
            }
        });

        return $data;
    }

    /** The template's look on top of what the user already set up: a logo and contact details stay. */
    private function look(array $template, string $palette): array
    {
        $now = $this->design->get();
        $look = $template['design'];
        $look['logo'] = $now['logo'];
        foreach (['text', 'copyright', 'social', 'contact'] as $key) {
            if (!empty($now['footer'][$key])) {
                $look['footer'][$key] = $now['footer'][$key];
            }
        }
        if ($palette !== '') {
            $look['palette'] = $palette;
            unset($look['colors']);
        }

        return $look;
    }

    /** Clear the way for new pages. Returns how many of the user's own pages were hidden. */
    private function makeRoom(): int
    {
        $listings = $this->listingPages();
        foreach ($this->applied() as $pageId => $updated) {
            if (!in_array((int) $pageId, $listings, true)) {
                $this->live()->where('id', (int) $pageId)->where('updated_at', $updated)
                    ->update(['is_deleted' => 1, 'is_home' => 0, 'url' => 'removed-' . (int) $pageId]);
            }
        }

        $hidden = 0;
        foreach ($this->live()->whereNotIn('id', $listings ?: [0])->get(['id', 'url', 'is_active']) as $row) {
            DB::table('content')->where('id', $row->id)->update([
                'is_active' => 0, 'is_home' => 0, 'url' => $this->freeSlug($row->url . '-old', (int) $row->id), 'updated_at' => now(),
            ]);
            $hidden += (int) $row->is_active;
        }
        $this->editor->clearCache();

        return $hidden;
    }

    /**
     * @param array<string, mixed> $template
     * @return array<string, int> slug in the template => page id
     */
    private function createPages(array $template): array
    {
        $ids = [];
        $moved = [];
        foreach ($template['pages'] as $index => $page) {
            $kind = $page['kind'] ?? 'page';
            $existing = $kind === 'page' ? null : $this->listings->find($kind === 'shop' ? 'product' : 'post');
            if ($existing !== null) {
                $id = $existing;
                DB::table('content')->where('id', $id)->update(['title' => $page['title'], 'is_active' => 1]);
            } else {
                $id = $kind === 'page' ? $this->content->create('page', $page['title']) : $this->listings->findOrCreate($kind === 'shop' ? 'product' : 'post');
                $this->editor->save($this->content->find('page', $id), ['title' => $page['title'], 'slug' => $page['slug'], 'description' => $page['description'] ?? '']);
            }
            DB::table('content')->where('id', $id)->update([
                'layout_file' => $kind === 'page' ? 'index.php' : 'layouts/' . $kind . '.php', 'position' => $index + 1, 'is_home' => $index === 0 ? 1 : 0,
            ]);
            $ids[$page['slug']] = $id;
            $slug = (string) DB::table('content')->where('id', $id)->value('url');
            if ($slug !== $page['slug']) {
                $moved[$page['slug']] = $slug;
            }
        }

        foreach ($template['pages'] as $page) {
            $doc = (string) json_encode(['sections' => $page['sections']]);
            foreach ($moved as $from => $to) {
                $doc = (string) preg_replace('/"page:' . preg_quote($from, '/') . '(?=["#])/', '"page:' . $to, $doc);
            }
            $this->pages->save($ids[$page['slug']], (array) json_decode($doc, true));
        }

        return $ids;
    }

    /**
     * @param array<string, mixed> $template
     * @param array<string, int> $ids
     */
    private function fillMenus(array $template, array $ids): void
    {
        foreach (['header_menu' => 'menu', 'footer_menu' => 'footer'] as $name => $key) {
            $menuId = (int) DB::table('menus')->where('item_type', 'menu')->where('title', $name)->value('id');
            if ($menuId === 0) {
                $menuId = (int) DB::table('menus')->insertGetId(['item_type' => 'menu', 'title' => $name, 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()]);
            }
            // Links the user typed in stay; links to pages are replaced by those of the new pages.
            foreach ($this->menus->all() as $menu) {
                foreach ($menu['id'] === $menuId ? $menu['items'] : [] as $item) {
                    if ($item['content_id'] !== null || preg_match('#^(\#|/?|https?://[^/]+/?)$#', $item['url']) === 1) {
                        $this->menus->delete($item['id']);
                    }
                }
            }

            $order = [];
            foreach ($template['pages'] as $page) {
                if ($page[$key] ?? $page['menu'] ?? true) {
                    $order[] = $this->menus->add($menuId, ['content_id' => $ids[$page['slug']], 'title' => $page['label'] ?? '']);
                }
            }
            $this->menus->reorder($menuId, $order);
        }
    }

    /** @param array<int, int> $ids */
    private function remember(array $ids): void
    {
        app()->option_manager->save([
            'option_key' => self::APPLIED, 'option_group' => 'flareweber',
            'option_value' => json_encode(DB::table('content')->whereIn('id', $ids)->pluck('updated_at', 'id')->all()),
        ]);
    }

    private function freeSlug(string $slug, int $id): string
    {
        return ContentEditor::slug($slug, $slug, $id);
    }
}
