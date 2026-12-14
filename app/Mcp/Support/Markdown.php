<?php

namespace App\Mcp\Support;

/**
 * Small helpers for the Markdown the MCP resources render.
 *
 * User-written text is kept from changing the document's structure:
 * single-line values (titles, names) are flattened to one line, and
 * multi-line bodies (descriptions, comments) go in a fenced block whose
 * fence is longer than any backtick run inside, so the content cannot
 * close it and start its own headings.
 */
class Markdown
{
    /**
     * Flatten to one line and trim; null and blank become $fallback.
     */
    public static function inline(mixed $value, string $fallback = ''): string
    {
        $text = trim((string) preg_replace('/\s+/u', ' ', (string) $value));

        return $text === '' ? $fallback : $text;
    }

    /**
     * A value for a table cell: one line, with pipes escaped.
     */
    public static function cell(mixed $value): string
    {
        return str_replace('|', '\|', self::inline($value));
    }

    /**
     * Wrap user-written Markdown in a fence it cannot break out of.
     */
    public static function fence(string $content, string $info = 'markdown'): string
    {
        preg_match_all('/`+/', $content, $runs);
        $longest = max([0, ...array_map('strlen', $runs[0])]);
        $fence = str_repeat('`', max(3, $longest + 1));

        return $fence.$info."\n".rtrim($content)."\n".$fence;
    }

    /**
     * A custom field value as text (see CustomFields::present()).
     */
    public static function value(mixed $value): string
    {
        return match (true) {
            is_bool($value) => $value ? 'yes' : 'no',
            is_array($value) => implode(', ', array_map(fn ($v) => self::value($v), $value)),
            default => self::inline($value),
        };
    }

    /**
     * "Name: value; Name: value" from a `{name: value}` map.
     */
    public static function pairs(array $values): string
    {
        $parts = [];

        foreach ($values as $name => $value) {
            $parts[] = self::inline($name).': '.self::value($value);
        }

        return implode('; ', $parts);
    }
}
