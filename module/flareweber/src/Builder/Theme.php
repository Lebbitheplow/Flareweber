<?php

namespace FlareWeber\Builder;

use RuntimeException;

/**
 * FlareWeber's own Microweber theme. Its files are small and written into
 * userfiles/templates, so they work the same in Docker, on the desktop and
 * after an update; the pages come from PageRenderer.
 */
class Theme
{
    public const NAME = 'flareweber';

    private const MARK = '.flareweber';

    /** file => Microweber's description of the layout, null for files that are only looked up by name */
    private const FILES = [
        'index.php' => ['static', 'Page', 1],
        'clean.php' => ['static', 'Empty page', 2],
        'layouts/shop.php' => ['dynamic', 'Shop', 3],
        'layouts/blog.php' => ['dynamic', 'Blog', 4],
        'layouts/inner.php' => null,
        'inner.php' => null,
        'post.php' => null,
        'product.php' => null,
        '404.php' => null,
    ];

    /** Write or refresh the theme. Cheap when nothing changed. */
    public static function install(): void
    {
        $css = self::css();
        $version = substr(md5($css . self::config() . implode('', array_map(self::file(...), array_keys(self::FILES)))), 0, 12);
        $folder = self::folder();
        if (is_file($folder . '/' . self::MARK) && file_get_contents($folder . '/' . self::MARK) === $version) {
            return;
        }
        if (!is_dir($folder . '/layouts') && !@mkdir($folder . '/layouts', 0775, true) && !is_dir($folder . '/layouts')) {
            throw new RuntimeException('The folder for the FlareWeber theme cannot be written: ' . $folder);
        }

        foreach (array_keys(self::FILES) as $file) {
            self::write($folder . '/' . $file, self::file($file));
        }
        self::write($folder . '/config.php', self::config());
        self::write($folder . '/site.css', $css);
        self::write($folder . '/' . self::MARK, $version);
    }

    public static function installed(): bool
    {
        return is_file(self::folder() . '/' . self::MARK);
    }

    /** Address of the site styles; changes with their content. */
    public static function stylesheet(): string
    {
        $version = is_file(self::folder() . '/' . self::MARK) ? (string) file_get_contents(self::folder() . '/' . self::MARK) : '0';

        return rtrim(SiteContent::home(), '/') . '/userfiles/templates/' . self::NAME . '/site.css?v=' . $version;
    }

    /** What the theme's files print. */
    public static function page(bool $found = true): string
    {
        $renderer = app(PageRenderer::class);

        return $found ? $renderer->current() : $renderer->notFound();
    }

    private static function folder(): string
    {
        return rtrim((string) \templates_dir(), '/\\') . '/' . self::NAME;
    }

    private static function css(): string
    {
        $css = '';
        foreach (glob(dirname(__DIR__, 2) . '/builder/css/*.css') ?: [] as $file) {
            $css .= file_get_contents($file);
        }

        return trim((string) preg_replace(['#/\*.*?\*/#s', '/\s*\n\s*/'], ['', "\n"], $css)) . "\n";
    }

    private static function file(string $file): string
    {
        $layout = self::FILES[$file];
        $about = $layout === null ? '' : "\n/*\n\ntype: layout\ncontent_type: {$layout[0]}\nname: {$layout[1]}\nposition: {$layout[2]}\n"
            . ($layout[1] === 'Shop' ? "is_shop: y\n" : '') . "description: {$layout[1]}\n\n*/";

        return "<?php{$about}\n\necho \\FlareWeber\\Builder\\Theme::page(" . ($file === '404.php' ? 'false' : '') . ");\n";
    }

    private static function config(): string
    {
        return <<<'PHP'
<?php

$config = [];
$config['name'] = 'FlareWeber';
$config['author'] = 'FlareWeber';
$config['version'] = 1.0;
$config['content'] = [
    ['title' => 'Home', 'content_type' => 'page', 'layout_file' => 'index.php', 'is_home' => 1],
];

PHP;
    }

    private static function write(string $file, string $content): void
    {
        $temporary = $file . '.' . bin2hex(random_bytes(3));
        if (@file_put_contents($temporary, $content) === false || !@rename($temporary, $file)) {
            @unlink($temporary);
            throw new RuntimeException('The FlareWeber theme cannot be written: ' . $file);
        }
    }
}
