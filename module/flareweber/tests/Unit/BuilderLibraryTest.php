<?php

namespace FlareWeber\Tests\Unit;

use FlareWeber\Builder\Design;
use FlareWeber\Builder\Library;
use FlareWeber\Builder\PageDocument;
use FlareWeber\Builder\RichText;
use PHPUnit\Framework\TestCase;

/** What ships with the builder: starter sites and page templates may only use things that exist. */
class BuilderLibraryTest extends TestCase
{
    private static Library $library;

    public static function setUpBeforeClass(): void
    {
        self::$library = BuilderParityTest::library();
    }

    public function testStarterSitesAndPageTemplatesSurviveSaving(): void
    {
        $documents = new PageDocument(self::$library, new RichText());
        $starters = self::$library->templates('templates');
        $pages = self::$library->templates('pages');
        self::assertGreaterThanOrEqual(12, count($starters));
        self::assertGreaterThanOrEqual(10, count($pages));

        foreach ($starters as $starter) {
            $slugs = array_column($starter['pages'], 'slug');
            self::assertSame(array_unique($slugs), $slugs, $starter['id']);
            foreach ($starter['pages'] as $page) {
                $this->assertUsable($documents, $page['sections'], $starter['id'] . '/' . $page['slug']);
                preg_match_all('~"page:([\w/-]+)~', (string) json_encode($page['sections'], JSON_UNESCAPED_SLASHES), $links);
                self::assertSame([], array_values(array_diff($links[1], $slugs)), $starter['id'] . '/' . $page['slug'] . ' links to a page it does not bring');
            }
        }
        foreach ($pages as $page) {
            $this->assertUsable($documents, $page['sections'], $page['id']);
        }
    }

    public function testEveryPhotoAndIconInUseExists(): void
    {
        $photos = array_column(self::$library->json('photos'), 'id');
        foreach ($photos as $id) {
            self::assertFileExists(self::$library->path('photos/' . $id . '.webp'));
            self::assertFileExists(self::$library->path('photos/thumbs/' . $id . '.webp'));
        }

        $used = [array_values(self::$library->sections()), self::$library->templates('templates'), self::$library->templates('pages'), self::$library->withPhotos(self::$library->json('samples'))];
        $icons = self::$library->json('icons');
        array_walk_recursive($used, function (mixed $value, int|string $key) use ($photos, $icons) {
            if ($key === 'src' && is_string($value) && $value !== '') {
                self::assertContains(basename($value, '.webp'), $photos, $value);
            }
            if ($key === 'icon' && is_string($value) && $value !== '') {
                self::assertArrayHasKey($value, $icons);
            }
        });
    }

    /** People should not be able to pick a look that nobody can read. */
    public function testEveryPaletteIsReadable(): void
    {
        foreach (self::$library->json('palettes') as $palette) {
            $c = $palette['colors'];
            foreach ([['text', 'bg'], ['text', 'soft'], ['muted', 'bg'], ['muted', 'soft'], ['brandText', 'brand'], ['darkText', 'dark']] as [$front, $back]) {
                self::assertGreaterThanOrEqual(4.5, Design::contrast($c[$front], $c[$back]), "{$palette['id']}: {$front} on {$back}");
            }
        }
    }

    public function testEveryFontFileExists(): void
    {
        $fonts = self::$library->json('fonts');
        foreach ($fonts['families'] as $id => $family) {
            self::assertNotEmpty($family['files'], $id);
            foreach ($family['files'] as $file) {
                self::assertFileExists(self::$library->path('fonts/' . $file['file']));
            }
        }
        foreach ($fonts['pairs'] as $pair) {
            self::assertArrayHasKey($pair['heading'], $fonts['families']);
            self::assertArrayHasKey($pair['body'], $fonts['families']);
        }
    }

    /** @param array<int, array<string, mixed>> $sections */
    private function assertUsable(PageDocument $documents, array $sections, string $where): void
    {
        $clean = $documents->clean(['sections' => $sections])['sections'];
        self::assertSame(array_column($sections, 'type'), array_column($clean, 'type'), $where);
        foreach ($sections as $i => $section) {
            $known = array_keys(self::$library->sections()[$section['type']]['fields']);
            self::assertSame([], array_values(array_diff(array_keys($section['props'] ?? []), $known)), $where . ' ' . $section['type']);
        }
    }
}
