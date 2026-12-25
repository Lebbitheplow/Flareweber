<?php

namespace FlareWeber\Tests\Unit;

use FlareWeber\Compiler\FrontendRuntime;
use FlareWeber\Compiler\HtmlCompiler;
use PHPUnit\Framework\TestCase;

class FrontendRuntimeTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/fw-runtime-' . bin2hex(random_bytes(4));
        mkdir($this->root . '/userfiles/modules/microweber/api', 0777, true);
        $this->write('api_settings.js', <<<'JS'
            libs: {
                slick: [
                    function () {
                        mw.require(mw.settings.libs_url + 'slick/slick.css', true);
                        mw.moduleCSS(mw.settings.libs_url + 'slick/slick-theme.css');
                        // mw.require(mw.settings.libs_url + 'slick/old.js');
                        mw.require(mw.settings.libs_url + 'slick/slick.min.js', true);
                    }
                ],
                bootstrap5: [
                    function () {
                        mw.require(mw.settings.libs_url + 'bootstrap5' + '/css/bootstrap.' + (document.documentElement.dir==='rtl' ? 'rtl.' : '') + 'min.css');
                        mw.lib.require('bootstrap5js')
                    }
                ],
                bootstrap5js: [
                    function () {
                        mw.require(mw.settings.libs_url + 'bootstrap5' + '/js/bootstrap.bundle.min.js');
                    }
                ],
                uppy: [
                    'uppy.min.js'
                ]
            }
            JS);
        $this->write('icon_selector.js', <<<'JS'
            'fontAwesome': {
                name: 'Font Awesome',
                load:  mw.settings.libs_url + 'fa' + '/css/fa.css',
            },
            'custom': {
                load:  null,
            }
            JS);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->root . '/userfiles/modules/microweber/api/*.js') ?: [] as $file) {
            unlink($file);
        }
        foreach (['/userfiles/modules/microweber/api', '/userfiles/modules/microweber', '/userfiles/modules', '/userfiles', ''] as $dir) {
            rmdir($this->root . $dir);
        }
    }

    public function testLibrariesResolveToTheirFiles(): void
    {
        $runtime = new FrontendRuntime($this->root);
        $libs = '/userfiles/modules/microweber/api/libs/';

        $this->assertSame([$libs . 'slick/slick.css', $libs . 'slick/slick-theme.css', $libs . 'slick/slick.min.js'], $runtime->filesRequiredBy("mw.lib.require('slick');"));
        $this->assertSame([$libs . 'bootstrap5/css/bootstrap.min.css', $libs . 'bootstrap5/js/bootstrap.bundle.min.js'], $runtime->filesRequiredBy('mw.lib.require("bootstrap5");'));
        $this->assertSame([$libs . 'uppy/uppy.min.js'], $runtime->filesRequiredBy("mw.lib.require('uppy')"));
        $this->assertSame([$libs . 'fa/css/fa.css'], $runtime->filesRequiredBy("mw.iconLoader().addIconSet('fontAwesome').addIconSet('custom')"));
        $this->assertSame(
            ['http://127.0.0.1/userfiles/modules/x/x.js'],
            $runtime->filesRequiredBy("mw.require('shop.js'); mw.require('http://127.0.0.1/userfiles/modules/x/x.js', true);\n// mw.lib.require('slick');")
        );
    }

    public function testPagesKeepTheirCarouselsButNotAdminCalls(): void
    {
        $out = (new HtmlCompiler(new FrontendRuntime($this->root)))->cleanHtml('<html><body>'
            . '<script>mw.lib.require("slick"); $(".s").slick();</script><script>mw.lib.require("slick");</script>'
            . '<script>$(".p").click(function(){ mw.reload_module("#m"); });</script>'
            . '<a onclick="mw.gallery(g, 1)">Photo</a><a onclick="mw.tools.open_module_modal(1)">Edit</a></body></html>');

        $this->assertSame(1, substr_count($out, 'slick.min.js'));
        $this->assertLessThan(strpos($out, '$(".s").slick()'), strpos($out, 'slick.min.js'));
        $this->assertStringNotContainsString('mw.lib', $out);
        $this->assertStringNotContainsString('reload_module', $out);
        $this->assertStringContainsString('mw.gallery(g, 1)', $out);
        $this->assertStringNotContainsString('open_module_modal', $out);
    }

    public function testLibrariesOfAModuleScriptAreLoadedBeforeIt(): void
    {
        $slider = $this->root . '/userfiles/modules/slider.js';
        file_put_contents($slider, 'function Slider() { mw.lib.require("uppy"); }');
        $compiler = new HtmlCompiler(new FrontendRuntime($this->root));
        $inline = $compiler->cleanHtml('<html><body><script>mw.require("http://127.0.0.1:8471/userfiles/modules/slider.js"); new Slider();</script></body></html>');
        $tag = $compiler->cleanHtml('<html><body><script src="/userfiles/modules/slider.js"></script></body></html>');
        unlink($slider);

        foreach ([$inline, $tag] as $out) {
            $this->assertStringContainsString('uppy.min.js', $out);
            $this->assertLessThan(strpos($out, 'modules/slider.js'), strpos($out, 'uppy.min.js'));
        }
        $this->assertSame([], (new FrontendRuntime($this->root))->filesRequiredByFile('/userfiles/../secret.js'));
    }

    public function testScriptIsOnlyBuiltInsideAnInstall(): void
    {
        $this->assertNull((new FrontendRuntime())->script());
        $this->write('hamburger.js', 'mw.MWSiteMobileMenu = function () {};');
        $this->assertStringContainsString('MWSiteMobileMenu', (string) (new FrontendRuntime($this->root))->script());
    }

    private function write(string $name, string $code): void
    {
        file_put_contents($this->root . '/userfiles/modules/microweber/api/' . $name, $code);
    }
}
