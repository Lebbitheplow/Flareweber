<?php

namespace FlareWeber\Compiler;

use DOMDocument;

/** Builds /fw/search.json, the index the storefront search page reads. */
class SearchIndex
{
    public const PATH = '/fw/search.json';

    /** Page furniture in themes that don't use <header>, <nav> and <footer>. */
    private const CHROME = '@id="header" or @id="footer" or @id="sidebar" or @id="blog-sidebar" or contains(@class, "module-menu") '
        . 'or contains(@class, "module-shop-cart ") or contains(@class, "module-breadcrumb") or contains(@class, "module-categories") '
        // Cards that show other products and posts, and what only helps to find the way.
        . 'or @class="s-skip" or @class="s-product" or @class="s-post"';

    private const TEXT_LIMIT = 2000;

    private const EXCERPT_LIMIT = 160;

    /**
     * @param array<string, DOMDocument> $pages  crawled pages, before scripts are injected
     * @param array<string, array{type: string, title: string, description: string, product?: array<string, mixed>}> $content  by page path
     * @return array<int, array<string, mixed>>
     */
    public function build(array $pages, array $content): array
    {
        $entries = [];

        foreach ($pages as $path => $doc) {
            if (preg_match('#/page/\d+$#', $path) === 1) {
                continue;
            }

            $row = $content[$path] ?? null;
            $text = $this->text($doc);
            $title = $row['title'] ?? $this->title($doc, $path);
            $product = $row['product'] ?? null;

            if ($product !== null && empty($product['is_active'])) {
                continue;
            }

            $entries[] = [
                't' => $title,
                'u' => PagePath::output($path),
                'd' => $this->clip(($row['description'] ?? '') ?: $text, self::EXCERPT_LIMIT, '...'),
                'x' => $this->clip($text, self::TEXT_LIMIT),
                'k' => $row['type'] ?? 'page',
                'p' => $product['price_cents'] ?? null,
                'i' => $product['image'] ?? null,
            ];
        }

        return $entries;
    }

    private function title(DOMDocument $doc, string $path): string
    {
        foreach (['//title', '//h1'] as $query) {
            $node = HtmlDocument::xpath($doc)->query($query)?->item(0);
            $title = $this->squash((string) $node?->textContent);
            if ($title !== '') {
                return $title;
            }
        }

        return $path;
    }

    private function text(DOMDocument $doc): string
    {
        $xpath = HtmlDocument::xpath($doc);
        $nodes = $xpath->query(
            '//body//text()[not(ancestor::script or ancestor::style or ancestor::noscript or ancestor::template '
            . 'or ancestor::header or ancestor::nav or ancestor::footer or ancestor::form or ancestor::button '
            . 'or ancestor::*[' . self::CHROME . '])]'
        );

        $parts = [];
        $length = 0;
        foreach ($nodes ?: [] as $node) {
            $part = $this->squash((string) $node->nodeValue);
            if ($part === '') {
                continue;
            }
            $parts[] = $part;
            $length += strlen($part);
            if ($length > self::TEXT_LIMIT * 4) {
                break;
            }
        }

        return implode(' ', $parts);
    }

    private function squash(string $text): string
    {
        return trim(preg_replace('/\s+/u', ' ', $text) ?? '');
    }

    private function clip(string $text, int $limit, string $suffix = ''): string
    {
        return mb_strlen($text) > $limit ? rtrim(mb_substr($text, 0, $limit)) . $suffix : $text;
    }
}
