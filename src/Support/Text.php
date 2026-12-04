<?php

namespace Msemeen\ErrorReporter\Support;

/**
 * Small, multibyte-safe text helpers with no framework dependencies.
 */
final class Text
{
    /**
     * Cut $text to at most $limit characters, adding $end when cut.
     * Never splits a multibyte character.
     */
    public static function limit(?string $text, int $limit, string $end = '...'): string
    {
        $text = (string) $text;

        if ($limit <= 0) {
            return '';
        }

        if (self::length($text) <= $limit) {
            return $text;
        }

        $endLength = self::length($end);

        if ($endLength >= $limit) {
            return self::substr($text, 0, $limit);
        }

        return rtrim(self::substr($text, 0, $limit - $endLength)).$end;
    }

    public static function length(string $text): int
    {
        if (function_exists('mb_strlen')) {
            return mb_strlen($text, 'UTF-8');
        }

        return strlen($text);
    }

    public static function substr(string $text, int $start, int $length): string
    {
        if (function_exists('mb_substr')) {
            return mb_substr($text, $start, $length, 'UTF-8');
        }

        return substr($text, $start, $length);
    }

    /**
     * Turn any value into a short printable string.
     *
     * @param  mixed  $value
     */
    public static function stringify($value, int $limit = 1000): string
    {
        if ($value === null) {
            return 'null';
        }

        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }

        if (is_scalar($value)) {
            return self::limit((string) $value, $limit);
        }

        if (is_object($value) && method_exists($value, '__toString')) {
            return self::limit((string) $value, $limit);
        }

        $json = json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);

        if ($json === false) {
            return is_object($value) ? get_class($value) : gettype($value);
        }

        return self::limit($json, $limit);
    }
}
