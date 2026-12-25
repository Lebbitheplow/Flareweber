<?php

namespace FlareWeber\Compiler;

use InvalidArgumentException;

/**
 * Redirect rules kept in the site settings and published as the Worker's
 * static `_redirects` rules.
 */
final class Redirects
{
    public const CODES = [301, 302, 307, 308];

    /** Cloudflare allows 2000 static rules; each redirect needs two lines. */
    public const MAX = 1000;

    /**
     * @param array<int, mixed> $rules
     * @return array<int, array{from: string, to: string, code: int}>
     */
    public static function clean(array $rules): array
    {
        $clean = [];

        foreach ($rules as $rule) {
            $from = self::source((string) (is_array($rule) ? ($rule['from'] ?? '') : ''));
            $to = self::target((string) (is_array($rule) ? ($rule['to'] ?? '') : ''));
            $code = (int) (is_array($rule) ? ($rule['code'] ?? 301) : 301);

            if (!in_array($code, self::CODES, true)) {
                throw new InvalidArgumentException('Redirect codes can be 301, 302, 307 or 308.');
            }
            if (self::samePage($from, $to)) {
                throw new InvalidArgumentException("{$from} redirects to itself.");
            }

            $clean[$from] = ['from' => $from, 'to' => $to, 'code' => $code];
        }

        if (count($clean) > self::MAX) {
            throw new InvalidArgumentException('A site can have up to ' . self::MAX . ' redirects.');
        }

        return array_values($clean);
    }

    /**
     * Record that a page moved. Older rules that pointed at the old address
     * follow it to the new one, and a rule leaving the new address is dropped,
     * so renaming back and forth can't build a loop.
     *
     * @param array<int, array{from: string, to: string, code: int}> $rules
     * @return array<int, array{from: string, to: string, code: int}>
     */
    public static function moved(array $rules, string $from, string $to): array
    {
        $from = PagePath::normalize($from);
        $to = PagePath::output($to);

        if ($from === '/' || self::samePage($from, $to)) {
            return $rules;
        }

        $result = [];
        foreach ($rules as $rule) {
            if ($rule['from'] === $from || self::samePage($rule['from'], $to)) {
                continue;
            }
            if (self::samePage($from, $rule['to'])) {
                $rule['to'] = $to;
            }
            $result[] = $rule;
        }

        $result[] = ['from' => $from, 'to' => $to, 'code' => 301];

        return array_slice($result, -self::MAX);
    }

    /**
     * `_redirects` file content. A rule whose source is a page that exists is
     * left out, because the rule would hide the page.
     *
     * @param array<int, array{from: string, to: string, code: int}> $rules
     * @param array<int, string> $routes
     */
    public static function file(array $rules, array $routes): string
    {
        $live = array_fill_keys(array_map(PagePath::normalize(...), $routes), true);
        $lines = [];

        foreach (array_slice($rules, 0, self::MAX) as $rule) {
            if (isset($live[$rule['from']])) {
                continue;
            }
            $from = self::encode($rule['from']);
            $lines[] = "{$from} {$rule['to']} {$rule['code']}";
            $lines[] = "{$from}/ {$rule['to']} {$rule['code']}";
        }

        return $lines === [] ? '' : implode("\n", $lines) . "\n";
    }

    private static function source(string $value): string
    {
        $value = trim($value);
        $path = str_starts_with($value, '/') ? $value : (string) parse_url($value, PHP_URL_PATH);
        $path = PagePath::normalize($path);

        if ($path === '/' || preg_match('/[\s*:?#]/', $path) === 1) {
            throw new InvalidArgumentException('The old address must be a path on this site, like /old-page.');
        }
        if (PagePath::isSkipped($path, ['api', 'fw'])) {
            throw new InvalidArgumentException("{$path} is used by the shop and can't be redirected.");
        }

        return $path;
    }

    private static function target(string $value): string
    {
        $value = trim($value);

        if (preg_match('/\s/', $value) === 1 || $value === '') {
            throw new InvalidArgumentException('The new address must be a path like /new-page or a full https:// address.');
        }
        if (preg_match('#^/(?!/)#', $value) === 1) {
            return $value;
        }
        if (preg_match('#^https?://[^/]+#i', $value) === 1 && filter_var($value, FILTER_VALIDATE_URL) !== false) {
            return $value;
        }

        throw new InvalidArgumentException('The new address must be a path like /new-page or a full https:// address.');
    }

    private static function samePage(string $from, string $to): bool
    {
        return str_starts_with($to, '/')
            && PagePath::normalize($from) === PagePath::normalize((string) parse_url($to, PHP_URL_PATH));
    }

    private static function encode(string $path): string
    {
        return implode('/', array_map('rawurlencode', explode('/', $path)));
    }
}
