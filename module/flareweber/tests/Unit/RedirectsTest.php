<?php

namespace FlareWeber\Tests\Unit;

use FlareWeber\Compiler\Redirects;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class RedirectsTest extends TestCase
{
    public function testCleansAndDeduplicatesRules(): void
    {
        $this->assertSame([
            ['from' => '/old', 'to' => 'https://example.com/x', 'code' => 302],
        ], Redirects::clean([
            ['from' => '/old/', 'to' => '/new'],
            ['from' => ' /old ', 'to' => 'https://example.com/x', 'code' => '302'],
        ]));
    }

    /** @return array<string, array{array<string, mixed>}> */
    public static function badRules(): array
    {
        return [
            'home' => [['from' => '/', 'to' => '/x']],
            'wildcard' => [['from' => '/a/*', 'to' => '/x']],
            'itself' => [['from' => '/a', 'to' => '/a/']],
            'code' => [['from' => '/a', 'to' => '/b', 'code' => 200]],
            'script' => [['from' => '/a', 'to' => 'javascript:alert(1)']],
            'protocol relative' => [['from' => '/a', 'to' => '//evil.example']],
            'second line' => [['from' => '/a', 'to' => "/b 301\n/c"]],
            'shop api' => [['from' => '/api/cart', 'to' => '/x']],
        ];
    }

    #[DataProvider('badRules')]
    public function testRejectsBadRules(array $rule): void
    {
        $this->expectException(InvalidArgumentException::class);
        Redirects::clean([$rule]);
    }

    public function testRenamingBackAndForthNeverLoops(): void
    {
        $rules = Redirects::moved([], '/a', '/b');
        $rules = Redirects::moved($rules, '/b', '/c');
        $this->assertSame(['/a', '/b'], array_column($rules, 'from'));
        foreach ($rules as $rule) {
            $this->assertStringStartsWith('/c', $rule['to']);
        }

        $rules = Redirects::moved($rules, '/c', '/a');
        $this->assertNotContains('/a', array_column($rules, 'from'));
        foreach ($rules as $rule) {
            $this->assertStringStartsWith('/a', $rule['to']);
        }
    }

    public function testFileLeavesOutRulesThatWouldHideAPage(): void
    {
        $rules = Redirects::clean([['from' => '/about', 'to' => '/x'], ['from' => '/gone', 'to' => '/about']]);

        $this->assertSame("/gone /about 301\n/gone/ /about 301\n", Redirects::file($rules, ['/', '/about']));
    }
}
