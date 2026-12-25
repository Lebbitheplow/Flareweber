<?php

namespace FlareWeber\Compiler;

use Illuminate\Support\Facades\DB;
use MicroweberPackages\Content\Models\Content;

/** Which CMS page, post, product or category each compiled path belongs to. */
class ContentMap
{
    /**
     * @param array<int, array<string, mixed>> $products from ProductExtractor
     * @return array<string, array{type: string, title: string, description: string, product?: array<string, mixed>}>
     */
    public function build(UrlContext $ctx, array $products): array
    {
        if (!class_exists(Content::class)) {
            return [];
        }

        $rewriter = new UrlRewriter($ctx);
        // A detached publish runs without a request, so Microweber builds links
        // on APP_URL, which can differ from the address being crawled.
        $base = rtrim((string) \site_url(), '/');
        $pathOf = function (callable $build) use ($base, $ctx, $rewriter): ?string {
            try {
                $link = (string) $build();
            } catch (\Throwable) {
                return null;
            }
            if ($base !== '' && ($link === $base || str_starts_with($link, $base . '/'))) {
                $link = $ctx->origin() . substr($link, strlen($base));
            }
            $local = $rewriter->resolve($link, '/');

            return $local === null ? null : PagePath::fromUrl($local)['path'];
        };
        $byId = array_column($products, null, 'id');
        $map = [];

        $rows = Content::query()
            ->whereIn('content_type', ['page', 'post', 'product'])
            ->where('is_active', 1)
            ->where(fn ($q) => $q->whereNull('is_deleted')->orWhere('is_deleted', 0))
            ->get(['id', 'title', 'description', 'content_type']);

        foreach ($rows as $row) {
            $path = $pathOf(fn () => app()->content_manager->link((int) $row->id));
            if ($path === null) {
                continue;
            }

            $entry = [
                'type' => (string) $row->content_type,
                'title' => trim((string) $row->title),
                'description' => trim(strip_tags((string) $row->description)),
            ];
            if (isset($byId[(int) $row->id])) {
                $entry['product'] = $byId[(int) $row->id];
            }

            $map[$path] = $entry;
        }

        // Microweber titles these after the page they hang on: "Shop" for every one.
        $categories = DB::table('categories')->where('data_type', 'category')
            ->where(fn ($q) => $q->whereNull('is_deleted')->orWhere('is_deleted', 0))
            ->get(['id', 'title', 'description']);
        foreach ($categories as $row) {
            $path = $pathOf(fn () => app()->category_manager->link((int) $row->id));
            if ($path !== null && !isset($map[$path])) {
                $map[$path] = [
                    'type' => 'category',
                    'title' => trim((string) $row->title),
                    'description' => trim(strip_tags((string) $row->description)),
                ];
            }
        }

        return $map;
    }
}
