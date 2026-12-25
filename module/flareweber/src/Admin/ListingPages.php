<?php

namespace FlareWeber\Admin;

use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * The shop and blog pages. Themes list products and posts only on these, and
 * their categories hang on them, so one is made when it is first needed.
 */
class ListingPages
{
    public function __construct(private readonly MenuRepository $menus)
    {
    }

    /** @param string $type product or post */
    public function find(string $type): ?int
    {
        $id = DB::table('content')->where('content_type', 'page')
            ->where(fn ($q) => $q->whereNull('is_deleted')->orWhere('is_deleted', 0))
            ->when(
                $type === 'product',
                fn ($q) => $q->where('is_shop', 1),
                fn ($q) => $q->where('subtype', 'dynamic')->where(fn ($q) => $q->whereNull('is_shop')->orWhere('is_shop', 0))
            )
            ->orderBy('id')
            ->value('id');

        return $id === null ? null : (int) $id;
    }

    public function findOrCreate(string $type): int
    {
        return $this->find($type) ?? $this->create($type);
    }

    private function create(string $type): int
    {
        [$title, $layout] = $type === 'product' ? ['Shop', 'shop.php'] : ['Blog', 'blog.php'];

        $data = [
            'title' => $title,
            'url' => ContentEditor::slug('', $title),
            'content_type' => 'page',
            'subtype' => 'dynamic',
            'is_shop' => $type === 'product' ? 1 : 0,
            'parent' => 0,
            'is_active' => 1,
        ];
        if (is_file(rtrim(\templates_dir(), '/\\') . '/' . InstallSettings::template() . '/layouts/' . $layout)) {
            $data['layout_file'] = 'layouts/' . $layout;
        }

        $id = \save_content($data);
        $id = is_array($id) ? ($id['id'] ?? 0) : $id;
        if (!is_numeric($id) || (int) $id <= 0) {
            throw new RuntimeException("Microweber did not create the {$title} page.");
        }

        FreeLayouts::apply();

        // Without a link nobody would find it.
        $menu = DB::table('menus')->where('item_type', 'menu')->orderByRaw("title = 'header_menu' desc")->orderBy('id')->value('id');
        if ($menu !== null) {
            $this->menus->add((int) $menu, ['content_id' => (int) $id]);
        }

        return (int) $id;
    }
}
