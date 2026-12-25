<?php

namespace FlareWeber\Tests\Unit;

use FlareWeber\Admin\FreeLayouts;
use PHPUnit\Framework\TestCase;

class FreeLayoutsTest extends TestCase
{
    private string $theme;

    protected function setUp(): void
    {
        $this->theme = sys_get_temp_dir() . '/fw-theme-' . bin2hex(random_bytes(4));
        mkdir($this->theme . '/layouts', 0777, true);
        mkdir($this->theme . '/modules/layouts/templates/blog', 0777, true);
        $premium = '<div class="mw-layout-notification-premim-version">Buy me</div>';
        foreach (['skin-1' => $premium, 'skin-2' => 'free', 'skin-10' => 'free', 'skin-18' => $premium] as $skin => $html) {
            file_put_contents("{$this->theme}/modules/layouts/templates/blog/{$skin}.php", $html);
        }
        foreach (['blog' => 18, 'news' => 2] as $layout => $skin) {
            file_put_contents("{$this->theme}/layouts/{$layout}.php", '<module type="layouts" template="blog/skin-' . $skin . '"/>');
        }
        file_put_contents($this->theme . '/../fw-outside.php', '<module type="layouts" template="blog/skin-18"/>');
    }

    protected function tearDown(): void
    {
        unlink($this->theme . '/../fw-outside.php');
        foreach (['modules/layouts/templates/blog', 'modules/layouts/templates', 'modules/layouts', 'modules', 'layouts', ''] as $dir) {
            array_map('unlink', array_filter(glob("{$this->theme}/{$dir}/*") ?: [], 'is_file'));
            rmdir("{$this->theme}/{$dir}");
        }
    }

    public function testPremiumBlockIsReplacedByTheFirstFreeOne(): void
    {
        $this->assertStringContainsString('template="blog/skin-2"', FreeLayouts::replacement($this->theme, 'layouts/blog.php'));
    }

    public function testOtherLayoutsAreLeftAlone(): void
    {
        $this->assertSame('', FreeLayouts::replacement($this->theme, 'layouts/news.php'));
        $this->assertSame('', FreeLayouts::replacement($this->theme, 'layouts/missing.php'));
        $this->assertSame('', FreeLayouts::replacement($this->theme, '../fw-outside.php'));
    }
}
