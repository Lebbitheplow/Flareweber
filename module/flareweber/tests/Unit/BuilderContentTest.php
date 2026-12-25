<?php

namespace FlareWeber\Tests\Unit;

use FlareWeber\Builder\Design;
use FlareWeber\Builder\PageDocument;
use FlareWeber\Builder\PageRenderer;
use FlareWeber\Builder\RichText;
use FlareWeber\Builder\StarterSites;
use FlareWeber\Compiler\HtmlDocument;
use FlareWeber\Compiler\SearchIndex;
use FlareWeber\Migration\LayoutImporter;
use PHPUnit\Framework\TestCase;

/** What people type or send into the builder, and what search engines read from it. */
class BuilderContentTest extends TestCase
{
    public function testRichTextKeepsFormattingAndDropsTheRest(): void
    {
        $text = new RichText();

        self::assertSame('<p>Hi <b>you</b></p>', $text->clean('<div onclick="x()">Hi <b style="color:red">you</b></div><script>alert(1)</script>'));
        self::assertSame('<p>me</p>', $text->clean('<p><a href="javascript:alert(1)">me</a></p>'));
        self::assertSame('<p>me</p>', $text->clean('<p><a href="//evil.example">me</a></p>'));
        self::assertSame('<p><a href="page:about#team">us</a></p>', $text->clean('<p><a href="page:about#team" target="x">us</a></p>'));
        self::assertSame('<p><a href="https://example.com/" target="_blank" rel="noopener">out</a></p>', $text->clean('<p><a href="https://example.com/">out</a></p>'));
        self::assertSame('<p>1 &lt; 2</p>', $text->clean('<p>1 &lt; 2<img src=x onerror=alert(1)></p>'));
        self::assertSame('', $text->clean('  '));
    }

    public function testPageDocumentsOnlyKeepWhatASectionHas(): void
    {
        $doc = $this->documents()->clean(['sections' => [
            ['id' => 'sabc1', 'type' => 'content-text', 'props' => ['heading' => " Two\nlines ", 'body' => '<p>x</p><style>*{}</style>', 'extra' => 'no'],
                'style' => ['tone' => 'neon', 'anchor' => '1 bad"', 'image' => ['src' => 'javascript:alert(1)'], 'hidden' => 1]],
            ['id' => 'sabc1', 'type' => 'content-text'],
            ['id' => 'x"><script>', 'type' => 'content-text'],
            ['type' => 'nothing-like-this'],
            'junk',
        ]]);

        self::assertCount(3, $doc['sections']);
        [$first, $second, $third] = $doc['sections'];
        self::assertSame('Two lines', $first['props']['heading']);
        self::assertSame('<p>x</p>', $first['props']['body']);
        self::assertArrayNotHasKey('extra', $first['props']);
        self::assertContains($first['style']['tone'], ['base', 'soft', 'brand', 'dark', 'image']);
        self::assertArrayNotHasKey('anchor', $first['style']);
        self::assertArrayNotHasKey('image', $first['style']);
        self::assertTrue($first['style']['hidden']);
        self::assertNotSame($first['id'], $second['id']);
        self::assertMatchesRegularExpression('/^s[a-z0-9]{3,20}$/', $third['id']);
        self::assertSame($doc, $this->documents()->clean($doc), 'Saving again changes nothing.');
    }

    public function testImagesMayOnlyComeFromTheSiteOrTheWeb(): void
    {
        $field = ['type' => 'image'];

        self::assertSame(['src' => '/a.webp', 'alt' => 'A', 'focus' => '10% 90%'], $this->documents()->value($field, ['src' => '/a.webp', 'alt' => 'A', 'focus' => '10% 90%']));
        foreach (['//evil.example/a.png', 'data:image/svg+xml,x', "/a.png'); color:red", '/a b.png', '', ['x']] as $src) {
            self::assertNull($this->documents()->value($field, ['src' => $src]));
        }
    }

    public function testADesignIsCompleteWhateverComesIn(): void
    {
        $design = new Design(BuilderParityTest::library(), $this->documents());
        $clean = $design->clean([
            'palette' => 'nope', 'colors' => ['brand' => '#ABCDEF', 'bg' => 'red;}body{display:none', 'x' => '#000000'],
            'fonts' => ['heading' => '../../etc', 'weight' => '700;x'], 'logoHeight' => 9999, 'header' => 'text', 'footer' => ['social' => 'x'],
        ]);

        self::assertSame('#abcdef', $clean['colors']['brand']);
        self::assertSame(Design::COLORS, array_keys($clean['colors']));
        self::assertMatchesRegularExpression('/^#[0-9a-f]{6}$/i', $clean['colors']['bg']);
        self::assertSame('700', $clean['fonts']['weight']);
        self::assertSame(90, $clean['logoHeight']);
        self::assertSame([], $clean['footer']['social']);
        self::assertSame($clean, $design->clean($clean));
        self::assertStringNotContainsString('display:none', $design->css($clean));
    }

    public function testPageTitlesNameTheSite(): void
    {
        self::assertSame('Fern & Fog', PageRenderer::titled('Home', 'Fern & Fog', true));
        self::assertSame('About | Fern & Fog', PageRenderer::titled('About', 'Fern & Fog', false));
        self::assertSame('Fern & Fog', PageRenderer::titled('Fern & Fog', 'Fern & Fog', false));
    }

    public function testTheDescriptionIsTheFirstRealSentence(): void
    {
        self::assertSame('We bake bread & cakes every morning, except on Monday.', PageRenderer::firstText('<p>Open now</p><p class="x">We bake <b>bread</b> &amp; cakes
            every morning, except on Monday.</p>'));
        self::assertSame('', PageRenderer::firstText('<h1>Hello</h1><p>Hi</p>'));
        $long = PageRenderer::firstText('<p>' . str_repeat('word ', 60) . '</p>');
        self::assertLessThanOrEqual(160, mb_strlen($long));
        self::assertStringEndsWith('word...', $long);
    }

    public function testTheNameOfTheSiteIsFilledIntoAStarterSite(): void
    {
        self::assertSame(['a' => ['Welcome to Olive'], 'n' => 3], StarterSites::named(['a' => ['Welcome to {name}'], 'n' => 3], 'Olive'));
    }

    public function testImportedPagesPointAtTheirNewCategoriesAndAddresses(): void
    {
        $doc = ['sections' => [['props' => ['category' => 4, 'number' => 4, 'more' => ['href' => 'page:shop#new'], 'body' => '<a href="page:about">a</a> page:about'], 'other' => ['category' => 9]]]];

        self::assertSame(
            ['sections' => [['props' => ['category' => 12, 'number' => 4, 'more' => ['href' => 'page:shop-2#new'], 'body' => '<a href="page:about-2">a</a> page:about'], 'other' => ['category' => 0]]]],
            LayoutImporter::relink($doc, [4 => 12], ['shop' => 'shop-2', 'about' => 'about-2'])
        );
    }

    public function testSearchSkipsCardsOfOtherProducts(): void
    {
        $page = HtmlDocument::parse('<!doctype html><html><head><title>Bowl</title></head><body><a class="s-skip" href="#main">Skip to content</a><main><h1>Bowl</h1><button>Add to cart</button>'
            . '<section><h2>More</h2><div class="s-product"><a>Mug</a></div><article class="s-post">News</article></section></main></body></html>');

        self::assertSame('Bowl More', (new SearchIndex())->build(['/bowl' => $page], [])[0]['x']);
    }

    private function documents(): PageDocument
    {
        return new PageDocument(BuilderParityTest::library(), new RichText());
    }
}
