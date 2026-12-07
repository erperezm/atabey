<?php

namespace App\Install;

/**
 * Builds a .env file from .env.example, replacing only the keys the installer knows.
 */
class EnvFile
{
    /**
     * @param  array<string, string|null>  $values  Key => value; null writes an empty value
     */
    public static function render(string $template, array $values): string
    {
        $lines = preg_split('/\R/', rtrim($template)) ?: [];
        $remaining = $values;

        foreach ($lines as $index => $line) {
            if (! preg_match('/^\s*#?\s*([A-Z][A-Z0-9_]*)\s*=/', $line, $match)) {
                continue;
            }

            $key = $match[1];
            if (array_key_exists($key, $remaining)) {
                $lines[$index] = $key.'='.self::format($remaining[$key]);
                unset($remaining[$key]);
            }
        }

        foreach ($remaining as $key => $value) {
            $lines[] = $key.'='.self::format($value);
        }

        return implode("\n", $lines)."\n";
    }

    /** Quotes a value when it needs it, escaping what the .env parser would expand. */
    public static function format(?string $value): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        if (preg_match('/^[A-Za-z0-9_.:\/@+=\-]+$/', $value)) {
            return $value;
        }

        return '"'.str_replace(['\\', '"', '$', "\n", "\r"], ['\\\\', '\\"', '\\$', '\\n', '\\r'], $value).'"';
    }
}
