<?php

namespace FlareWeber\Compiler;

use DOMDocument;
use DOMElement;

/**
 * Corrects what Microweber writes into <head> for a site that is authored on
 * a local address: the local host as the brand, "Microweber" as the site
 * name, titles with their punctuation removed, and empty tags.
 */
final class PageMetadata
{
    public function __construct(
        private readonly string $siteName,
        private readonly string $authoringHost,
        private readonly ?string $publicUrl
    ) {
    }

    /** @param array{type?: string, title: string}|null $content the CMS row behind this page */
    public function apply(DOMDocument $doc, string $path, ?array $content): void
    {
        $xpath = HtmlDocument::xpath($doc);
        $title = (string) ($content['title'] ?? '');

        foreach ($xpath->query('//head/title') ?: [] as $node) {
            $node->textContent = ($content['type'] ?? '') === 'category' && $title !== '' && !str_contains($node->textContent, $title)
                ? $title
                : $this->restore($node->textContent, $title);
        }

        foreach (iterator_to_array($xpath->query('//head/meta[starts-with(@property, "og:") or starts-with(@name, "twitter:")]') ?: []) as $meta) {
            if (!$meta instanceof DOMElement) {
                continue;
            }
            $property = $meta->getAttribute('property') ?: $meta->getAttribute('name');
            if ($property === 'og:site_name') {
                $meta->setAttribute('content', $this->siteName);
            } elseif (trim($meta->getAttribute('content')) === '') {
                HtmlDocument::remove($meta);
            } elseif ($this->publicUrl !== null && str_ends_with($property, ':image') && preg_match('#^/(?!/)#', $meta->getAttribute('content')) === 1) {
                // Other sites show it, so it needs the whole address.
                $meta->setAttribute('content', rtrim($this->publicUrl, '/') . $meta->getAttribute('content'));
            } elseif (str_ends_with($property, ':title')) {
                $meta->setAttribute('content', $this->restore($meta->getAttribute('content'), $title));
            }
        }

        $this->structuredData($doc, $title);
        $this->canonical($doc, $path);
    }

    private function structuredData(DOMDocument $doc, string $title): void
    {
        $seen = [];
        foreach (iterator_to_array(HtmlDocument::xpath($doc)->query('//script[@type="application/ld+json"]') ?: []) as $script) {
            $data = json_decode($script->textContent, true);
            if (!is_array($data)) {
                continue;
            }

            $data = $this->clean($data, $title);
            // "<" is escaped so a title can't close the script tag.
            $json = (string) json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG);
            if (isset($seen[$json])) {
                HtmlDocument::remove($script);

                continue;
            }
            $seen[$json] = true;
            $script->textContent = $json;
        }
    }

    /**
     * @param array<int|string, mixed> $data
     * @return array<int|string, mixed>
     */
    private function clean(array $data, string $title): array
    {
        $out = [];
        foreach ($data as $key => $value) {
            if (is_array($value)) {
                $value = $this->clean($value, $title);
            }
            if ($value === '' || $value === false || $value === null || $value === []) {
                continue;
            }
            if ($key === 'author' && is_string($value)) {
                // A login name on the authoring computer.
                $value = ['@type' => 'Organization', 'name' => $this->siteName];
            } elseif ($key === 'name' && is_string($value)) {
                $value = in_array($value, [$this->authoringHost, 'Microweber'], true) ? $this->siteName : $this->restore($value, $title);
            }
            $out[$key] = $value;
        }

        return array_is_list($data) ? array_values($out) : $out;
    }

    private function canonical(DOMDocument $doc, string $path): void
    {
        $head = HtmlDocument::head($doc);
        if ($this->publicUrl === null || $head === null || $path === '/404'
            || (HtmlDocument::xpath($doc)->query('//link[@rel="canonical"]')?->length ?? 0) > 0) {
            return;
        }

        $link = $doc->createElement('link');
        $link->setAttribute('rel', 'canonical');
        $link->setAttribute('href', rtrim($this->publicUrl, '/') . PagePath::output($path));
        $head->appendChild($link);
    }

    /** Put back the punctuation Microweber strips: "Bob s Mug" becomes "Bob's Mug" again. */
    private function restore(string $text, string $title): string
    {
        $words = preg_split('/[^\p{L}\p{N}]+/u', $title, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        if ($words === []) {
            return $text;
        }
        $pattern = '/(?<![\p{L}\p{N}])' . implode('[^\p{L}\p{N}]+', array_map(fn ($word) => preg_quote($word, '/'), $words)) . '(?![\p{L}\p{N}])/u';

        return preg_replace_callback($pattern, fn () => $title, $text, 1) ?? $text;
    }
}
