<?php

namespace FlareWeber\Compiler;

use DOMDocument;
use FlareWeber\Models\Site;

/**
 * Pages the storefront needs that don't exist in the CMS. Each one is the
 * home page layout with its content swapped for a container that the store
 * script fills in.
 */
class SystemPages
{
    public function __construct(private readonly HtmlCompiler $html)
    {
    }

    /**
     * @param array{ecommerce: bool, forms: bool, accounts: bool, search: bool} $features
     * @return array<string, DOMDocument> path => page; paths the CMS already uses are left alone
     */
    public function build(CrawlResult $crawl, Site $site, array $features): array
    {
        $home = $crawl->pages['/'] ?? null;
        $pages = [
            '/404' => $crawl->notFound ?? $this->page($home, $site, 'Page not found',
                '<h1>Page not found</h1>'
                . '<p>The page you were looking for does not exist or has moved.</p>'
                . '<p><a href="/">Back to the home page</a></p>', 'fw-not-found'),
            '/thank-you' => $this->page($home, $site, 'Thank you for your order',
                '<h1>Thank you for your order</h1>'
                . '<p id="fw-order-status">Loading your order details...</p>'
                . '<div id="fw-order-summary"></div>'
                . '<p><a href="/">Continue shopping</a></p>', 'fw-thank-you'),
        ];

        if ($features['accounts'] && !isset($crawl->pages['/account'])) {
            $pages['/account'] = $this->page($home, $site, 'Your account',
                '<h1>Your account</h1><div id="fw-account"></div>'
                . '<noscript><p>Turn on JavaScript to sign in.</p></noscript>', 'fw-account-page');
        }

        if ($features['search'] && !isset($crawl->pages['/search'])) {
            $pages['/search'] = $this->page($home, $site, 'Search',
                '<h1>Search</h1><div id="fw-search"></div>'
                . '<noscript><p>Turn on JavaScript to search this site.</p></noscript>', 'fw-search-page');
        }

        return $pages;
    }

    public function placeholder(Site $site): DOMDocument
    {
        return HtmlDocument::parse($this->html->standalonePage(
            (string) $site->name,
            'Coming soon',
            '<h1>' . e((string) $site->name) . '</h1><p>This site has no published home page yet. '
            . 'Make a home page and publish again.</p>'
        ));
    }

    private function page(?DOMDocument $home, Site $site, string $title, string $content, string $class): DOMDocument
    {
        $fragment = '<section class="container ' . $class . '" style="padding:48px 0">' . $content . '</section>';

        return $home !== null
            ? $this->html->deriveFromLayout($home, $title . ' | ' . $site->name, $fragment)
            : HtmlDocument::parse($this->html->standalonePage((string) $site->name, $title, $fragment));
    }
}
