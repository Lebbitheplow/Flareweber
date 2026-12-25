<?php

namespace FlareWeber\Tests\Unit;

use FlareWeber\Compiler\HtmlDocument;
use FlareWeber\Compiler\PageMetadata;
use PHPUnit\Framework\TestCase;

class PageMetadataTest extends TestCase
{
    public function testHeadIsCorrectedForThePublicSite(): void
    {
        $product = '{"@type":"Product","name":"Bob s Mug","brand":{"@type":"Brand","name":"127.0.0.1"},"sku":"","author":"admin"}';
        $doc = HtmlDocument::parse('<html><head><title>Bob s Mug | Shop</title>'
            . '<meta property="og:title" content="Bob s Mug"><meta property="og:site_name" content="Microweber">'
            . '<meta property="og:description" content="">'
            . "<script type=\"application/ld+json\">{$product}</script><script type=\"application/ld+json\">{$product}</script>"
            . '</head><body></body></html>');

        (new PageMetadata('Test Shop', '127.0.0.1', 'https://shop.example.com'))->apply($doc, '/bobs-mug', ['title' => "Bob's Mug"]);
        $out = HtmlDocument::serialize($doc);

        $this->assertStringContainsString("<title>Bob's Mug | Shop</title>", $out);
        $this->assertStringContainsString('property="og:title" content="Bob\'s Mug"', $out);
        $this->assertStringContainsString('property="og:site_name" content="Test Shop"', $out);
        $this->assertStringNotContainsString('og:description', $out);
        $this->assertStringContainsString('<link rel="canonical" href="https://shop.example.com/bobs-mug/">', $out);
        $this->assertSame(1, substr_count($out, 'ld+json'), 'duplicates are dropped');
        $this->assertStringContainsString('"brand":{"@type":"Brand","name":"Test Shop"}', $out);
        $this->assertStringContainsString('"author":{"@type":"Organization","name":"Test Shop"}', $out);
        $this->assertStringNotContainsString('"sku"', $out);
    }

    public function testCategoryPagesAreTitledAfterTheCategory(): void
    {
        $doc = HtmlDocument::parse('<html><head><title>Shop</title></head><body></body></html>');
        (new PageMetadata('S', '127.0.0.1', null))->apply($doc, '/shop/mugs', ['type' => 'category', 'title' => 'Mugs']);

        $this->assertStringContainsString('<title>Mugs</title>', HtmlDocument::serialize($doc));
    }

    public function testATitleCannotCloseTheScriptTag(): void
    {
        $doc = HtmlDocument::parse('<html><head><title>x</title><script type="application/ld+json">{"name":"a \u003C/script\u003E b"}</script></head><body></body></html>');
        (new PageMetadata('S', '127.0.0.1', null))->apply($doc, '/', null);

        $this->assertStringContainsString('\u003C/script\u003E', HtmlDocument::serialize($doc));
        $this->assertStringNotContainsString('canonical', HtmlDocument::serialize($doc));
    }
}
