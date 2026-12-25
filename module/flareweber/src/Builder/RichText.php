<?php

namespace FlareWeber\Builder;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMText;

/** Keeps the few tags the text fields offer; everything else becomes plain text. */
class RichText
{
    private const KEEP = ['p', 'br', 'b', 'strong', 'i', 'em', 'u', 's', 'a', 'ul', 'ol', 'li', 'h2', 'h3', 'h4', 'blockquote'];

    /** Removed together with what is in them. */
    private const DROP = ['script', 'style', 'iframe', 'object', 'embed', 'template', 'noscript', 'svg', 'math', 'title', 'textarea', 'select', 'form'];

    public function clean(string $html): string
    {
        if (trim($html) === '') {
            return '';
        }

        $doc = new DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="UTF-8"><body>' . $html . '</body>', LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $body = $doc->getElementsByTagName('body')->item(0);

        return $body === null ? '' : trim($this->children($body));
    }

    private function children(DOMNode $node): string
    {
        $out = '';
        foreach ($node->childNodes as $child) {
            if ($child instanceof DOMText) {
                $out .= htmlspecialchars($child->data, ENT_NOQUOTES, 'UTF-8');
            } elseif ($child instanceof DOMElement) {
                $out .= $this->element($child);
            }
        }

        return $out;
    }

    private function element(DOMElement $el): string
    {
        $tag = strtolower($el->tagName);
        if (in_array($tag, self::DROP, true)) {
            return '';
        }
        // Browsers start a new line in editable text with a div.
        $tag = ['div' => 'p', 'h1' => 'h2', 'h5' => 'h4', 'h6' => 'h4'][$tag] ?? $tag;
        if ($tag === 'br') {
            return '<br>';
        }
        $inner = $this->children($el);
        if (!in_array($tag, self::KEEP, true)) {
            return $inner;
        }
        if ($tag === 'p' && preg_match('#<(p|ul|ol|h[2-4]|blockquote)[ >]#', $inner) === 1) {
            return $inner;
        }
        if ($tag === 'a') {
            $href = trim($el->getAttribute('href'));
            if (preg_match('~^(https?://|mailto:|tel:|page:|/(?!/)|#)[^\s<>"]*$~iD', $href) !== 1) {
                return $inner;
            }
            $outside = preg_match('/^https?:/i', $href) === 1;

            return '<a href="' . htmlspecialchars($href, ENT_QUOTES, 'UTF-8') . '"' . ($outside ? ' target="_blank" rel="noopener"' : '') . '>' . $inner . '</a>';
        }

        return "<{$tag}>{$inner}</{$tag}>";
    }
}
