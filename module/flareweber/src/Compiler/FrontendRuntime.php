<?php

namespace FlareWeber\Compiler;

/**
 * The part of Microweber's browser runtime that public pages need once its
 * admin bundle is removed: which library files a script asks for, and a small
 * window.mw with the mobile menu, photo viewer and element helpers.
 */
class FrontendRuntime
{
    public const PATH = '/fw/vendor/mw.js';

    private const CORE = '/userfiles/modules/microweber/';

    /** Microweber sources that work on their own on top of jQuery. */
    private const SOURCES = ['api/tools/element.js', 'api/tools/spinner.js', 'api/tools/gallery.js', 'api/hamburger.js'];

    /** @var array<string, array<int, string>>|null library name => file URLs */
    private ?array $libraries = null;

    /** @var array<string, string>|null icon set name => stylesheet URL */
    private ?array $iconSets = null;

    /** @param string|null $root directory that holds userfiles/ */
    public function __construct(private readonly ?string $root = null)
    {
    }

    /**
     * Files an inline script loads with mw.lib.require(), mw.require(),
     * mw.moduleCSS() or an icon set, in order.
     *
     * @return array<int, string>
     */
    public function filesRequiredBy(string $script): array
    {
        preg_match_all(
            '#(?:mw\.(lib\.require|require|moduleCSS|moduleJS)|\.(addIconSet))\(\s*["\']([^"\']+)["\']#',
            (string) preg_replace('#^\s*//.*$#m', '', $script),
            $calls,
            PREG_SET_ORDER
        );

        $files = [];
        foreach ($calls as [, $loader, $icons, $name]) {
            if ($icons !== '') {
                $files[] = $this->iconSets()[$name] ?? null;
            } elseif ($loader === 'lib.require') {
                array_push($files, ...$this->library($name));
            } elseif (preg_match('#^(https?:/)?/.+\.(js|css)(\?.*)?$#i', $name) === 1) {
                // A bare name such as "shop.js" is part of the removed runtime.
                $files[] = $name;
            }
        }

        return array_values(array_unique(array_filter($files)));
    }

    /**
     * Files a local script file loads the same way, so they can go before it.
     *
     * @return array<int, string>
     */
    public function filesRequiredByFile(string $url): array
    {
        $path = (string) parse_url($url, PHP_URL_PATH);
        if ($this->root === null || !str_starts_with($path, '/userfiles/') || str_contains($path, '..') || str_starts_with($path, self::CORE)) {
            return [];
        }
        $file = rtrim($this->root, '/') . rawurldecode($path);

        return is_file($file) ? $this->filesRequiredBy((string) file_get_contents($file)) : [];
    }

    /** window.mw for public pages, or null outside a Microweber install. */
    public function script(): ?string
    {
        $parts = [];
        foreach (self::SOURCES as $source) {
            $code = $this->read($source);
            if ($code !== null) {
                $parts[] = "try {\n{$code}\n} catch (e) { console.error(e); }";
            }
        }
        if ($parts === []) {
            return null;
        }

        $shim = (string) file_get_contents(dirname(__DIR__, 2) . '/resources/js/runtime/mw.js');

        return $shim . "\n(function (mw) {\n" . implode("\n", $parts) . "\n})(window.mw);\n";
    }

    /**
     * @param array<string, true> $seen
     * @return array<int, string>
     */
    private function library(string $name, array $seen = []): array
    {
        $this->libraries ??= $this->parseLibraries();
        if (isset($seen[$name])) {
            return [];
        }
        $seen[$name] = true;

        $files = [];
        foreach ($this->libraries[$name] ?? [] as $file) {
            if (str_starts_with($file, '@')) {
                array_push($files, ...$this->library(substr($file, 1), $seen));
            } else {
                $files[] = $file;
            }
        }

        return $files;
    }

    /** @return array<string, array<int, string>> */
    private function parseLibraries(): array
    {
        $source = (string) preg_replace(['#/\*.*?\*/#s', '#^\s*//.*$#m'], '', (string) $this->read('api/api_settings.js'));
        preg_match_all('#^\s*([A-Za-z0-9_]+)\s*:\s*\[(.*?)^\s*\]#ms', $source, $entries, PREG_SET_ORDER);

        $libraries = [];
        foreach ($entries as [, $name, $body]) {
            $files = [];
            preg_match_all('#mw\.(lib\.require|require|moduleCSS)\((.+)\)|^\s*["\']([^"\']+\.(?:js|css))["\']#m', $body, $lines, PREG_SET_ORDER);
            foreach ($lines as $line) {
                if (isset($line[3])) {
                    $files[] = self::CORE . "api/libs/{$name}/{$line[3]}";
                } elseif ($line[1] === 'lib.require') {
                    $files[] = '@' . trim($line[2], " \"'");
                } else {
                    $files[] = $this->evaluate($line[2]);
                }
            }
            $libraries[$name] = array_values(array_filter($files));
        }

        return $libraries;
    }

    /** @return array<string, string> */
    private function iconSets(): array
    {
        if ($this->iconSets === null) {
            $this->iconSets = [];
            preg_match_all("#^\s*'?(\w+)'?\s*:\s*\{\s*$|^\s*load:\s*(.+?),?\s*$#m", (string) $this->read('api/icon_selector.js'), $lines, PREG_SET_ORDER);
            $set = null;
            foreach ($lines as $line) {
                if ($line[1] !== '') {
                    $set = $line[1];
                } elseif ($set !== null && ($url = $this->evaluate($line[2])) !== null) {
                    $this->iconSets[$set] = $url;
                }
            }
        }

        return $this->iconSets;
    }

    /** "mw.settings.libs_url + 'slick/slick.css', true" => the root-relative URL. */
    private function evaluate(string $expression): ?string
    {
        $bases = ['libs_url' => self::CORE . 'api/libs/', 'modules_url' => '/userfiles/modules/', 'includes_url' => self::CORE];
        // Conditional parts such as the right-to-left variant use their default.
        $expression = (string) preg_replace('#\([^()]*\?[^()]*\)#', "''", $expression);
        if (preg_match('#^\s*mw\.settings\.(\w+)((?:\s*\+\s*["\'][^"\']*["\'])+)#', $expression, $m) !== 1 || !isset($bases[$m[1]])) {
            return null;
        }
        preg_match_all('#["\']([^"\']*)["\']#', $m[2], $pieces);

        return $bases[$m[1]] . ltrim(implode('', $pieces[1]), '/');
    }

    private function read(string $file): ?string
    {
        $path = $this->root === null ? '' : rtrim($this->root, '/') . self::CORE . $file;

        return $path !== '' && is_file($path) ? (string) file_get_contents($path) : null;
    }
}
