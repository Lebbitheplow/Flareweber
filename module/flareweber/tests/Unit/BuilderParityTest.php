<?php

namespace FlareWeber\Tests\Unit;

use FlareWeber\Builder\Design;
use FlareWeber\Builder\Library;
use FlareWeber\Builder\PageDocument;
use FlareWeber\Builder\RichText;
use FlareWeber\Builder\Template;
use PHPUnit\Framework\TestCase;

/**
 * The editor draws pages with builder/engine.js, published pages come from
 * Template.php. What people see while editing has to be what gets published.
 */
class BuilderParityTest extends TestCase
{
    private const LINKS = ['contact' => '/contact', 'about' => '/about', 'home' => '/'];

    public function testEverySectionLooksTheSameInTheEditorAndOnTheSite(): void
    {
        $library = self::library();
        $feeds = self::feeds();
        $php = new Template($library->json('icons'), self::LINKS, $feeds);
        $jobs = [];
        $expected = [];

        foreach ($library->sections() as $id => $def) {
            foreach (['base', 'brand', 'image'] as $n => $tone) {
                $item = ['id' => 's' . $n . 'abc', 'type' => $id, 'props' => $n === 1 ? self::awkward($def['fields']) : [], 'style' => [
                    'tone' => $tone, 'space' => 'l', 'pattern' => $n === 2 ? 'dots' : 'none', 'anchor' => $n === 1 ? 'here' : '',
                    'image' => ['src' => '/userfiles/a.webp', 'alt' => '', 'focus' => '20% 80%'],
                ]];
                $jobs[] = ['def' => $def, 'item' => $item, 'first' => $n === 0];
                $expected[] = $php->section($def, $item, $n === 0);
            }
        }

        $actual = self::node(<<<'JS'
            out = input.jobs.map(j => FWB.section(j.def, j.item, { icons: input.icons, links: input.links, data: input.data, first: j.first }));
            JS, ['jobs' => $jobs, 'icons' => (object) $library->json('icons'), 'links' => self::LINKS, 'data' => $feeds]);

        self::assertGreaterThan(200, count($expected));
        foreach ($expected as $i => $html) {
            self::assertSame($html, $actual[$i], $jobs[$i]['item']['type'] . ' ' . $jobs[$i]['item']['style']['tone']);
            self::assertStringNotContainsString('{{', $html);
        }
    }

    public function testHeaderFooterAndDesignMatch(): void
    {
        $library = self::library();
        $design = new Design($library, new PageDocument($library, new RichText()));
        $menu = [['title' => 'Home', 'url' => '/', 'current' => true, 'sub' => null], ['title' => 'Bob\'s "shop"', 'url' => '/shop', 'current' => false, 'sub' => ['list' => [
            ['title' => 'Cups', 'url' => '/shop/cups', 'current' => false, 'sub' => null],
        ]]]];
        $php = new Template($library->json('icons'), self::LINKS);

        foreach ([[], ['pill' => true, 'radius' => 'l', 'size' => 's', 'fonts' => ['heading' => 'parisienne', 'body' => 'lora', 'weight' => 400]]] as $input) {
            $look = $design->clean($input);
            $data = $look['header'] + ['logo' => null, 'name' => 'A & B', 'home' => '/', 'menu' => $menu];
            $actual = self::node(<<<'JS'
                const f = input.families;
                out = [FWB.css(input.design, f), FWB.fontFaces([input.design.fonts.heading, input.design.fonts.body], f, input.base),
                    FWB.render(input.header, input.data, { icons: input.icons, links: {} })];
                JS, ['design' => $look, 'families' => $library->json('fonts')['families'], 'base' => $library->url(), 'header' => $library->chrome('header'), 'data' => $data, 'icons' => (object) $library->json('icons')]);

            self::assertSame($design->css($look), $actual[0]);
            self::assertSame($design->fontFaces($look), $actual[1]);
            self::assertSame($php->render($library->chrome('header'), $data), $actual[2]);
        }
    }

    public static function library(): Library
    {
        return new Library(null, '/userfiles/modules/flareweber/builder');
    }

    /** @return mixed what the script assigned to `out` */
    private static function node(string $script, array $input): mixed
    {
        if (trim((string) shell_exec('node --version 2>/dev/null')) === '') {
            self::markTestSkipped('Node is not installed.');
        }
        $folder = sys_get_temp_dir() . '/fw-parity-' . bin2hex(random_bytes(4));
        mkdir($folder);
        try {
            file_put_contents($folder . '/input.json', json_encode($input, JSON_THROW_ON_ERROR));
            file_put_contents($folder . '/run.js', 'const FWB = require(' . json_encode(dirname(__DIR__, 2) . '/builder/engine.js') . '); const input = JSON.parse(require("fs").readFileSync(__dirname + "/input.json", "utf8")); let out;'
                . $script . '; process.stdout.write(JSON.stringify(out));');
            $result = json_decode((string) shell_exec('node ' . escapeshellarg($folder . '/run.js') . ' 2>&1'), true);
        } finally {
            array_map('unlink', glob($folder . '/*') ?: []);
            rmdir($folder);
        }
        self::assertIsArray($result, 'The editor could not draw this.');

        return $result;
    }

    /** Values that go wrong when the two sides escape or resolve differently. */
    private static function awkward(array $fields): array
    {
        $values = [];
        foreach ($fields as $key => $field) {
            $values[$key] = match ($field['type']) {
                'text' => str_contains($key, 'video') ? 'https://www.youtube.com/watch?v=abcdefghijk' : (str_contains($key, 'address') ? "https://example.com/a?b=1&c='x'(y)*!" : '<b>"Tom" & \'Jerry\'</b> é ✓'),
                'area' => "Line one\nline <two>\r\nline three",
                'rich' => '<p>Hi <a href="page:about#team">us</a> and <a href="page:nowhere">them</a></p>',
                'image' => ['src' => '/userfiles/media/a b.jpg', 'alt' => '"quoted"', 'focus' => '10% 100%'],
                'icon' => 'heart',
                'button' => ['label' => 'Go & see', 'href' => $key === 'primary' ? 'https://example.com/?a=1&b=2' : 'javascript:alert(1)'],
                'link' => 'tel:+31 6',
                'toggle' => true,
                'number' => 2,
                'category' => 7,
                'select' => (string) array_key_last($field['options']),
                'list' => [self::awkward($field['fields']), Library::complete($field['fields'], [])],
                default => '',
            };
        }

        return $values;
    }

    private static function feeds(): array
    {
        $product = ['id' => 5, 'title' => 'Mug <1>', 'url' => '/shop/mug', 'price' => '$5.00', 'was' => '$7.00', 'soldOut' => false, 'options' => false, 'categories' => [7], 'image' => ['src' => '/a.jpg', 'alt' => 'Mug']];
        $post = ['id' => 9, 'title' => 'News', 'url' => '/blog/news', 'date' => '1 May 2026', 'summary' => 'Short', 'categories' => [7], 'image' => null];
        $page = fn (int $n) => ['n' => $n, 'url' => '/shop?page=' . $n, 'current' => $n === 1];

        return [
            'products' => [$product, ['id' => 6, 'soldOut' => true, 'was' => '', 'image' => null, 'categories' => [7]] + $product, ['id' => 7, 'options' => true, 'categories' => []] + $product],
            'posts' => [$post, ['image' => ['src' => '/b.jpg', 'alt' => '']] + $post],
            'categories' => [['id' => 7, 'title' => 'Cups', 'url' => '/shop/cups', 'image' => null, 'categories' => [7]]],
            'listing' => ['products' => [$product], 'posts' => [$post], 'title' => '', 'chips' => ['list' => [['title' => 'All', 'url' => '/shop', 'current' => true]]], 'pages' => ['list' => [$page(1), $page(2)]]],
        ];
    }
}
