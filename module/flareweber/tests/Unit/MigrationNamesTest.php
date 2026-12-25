<?php

namespace FlareWeber\Tests\Unit;

use Illuminate\Support\Str;
use PHPUnit\Framework\TestCase;

/** Microweber's installer silently skips a migration whose class it cannot find by name. */
class MigrationNamesTest extends TestCase
{
    public function testEveryMigrationIsAClassNamedAfterItsFile(): void
    {
        $files = glob(dirname(__DIR__, 2) . '/database/migrations/*.php');
        $this->assertNotEmpty($files);

        foreach ($files as $file) {
            $class = Str::studly(implode('_', array_slice(explode('_', basename($file, '.php')), 4)));
            $this->assertStringContainsString("class {$class} extends Migration", (string) file_get_contents($file), $file);
        }
    }
}
