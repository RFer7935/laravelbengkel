<?php

namespace App\Services;

class LocalNumberParser
{
    /**
     * Parse a value into a float using Indonesian locale conventions,
     * or return null when the value cannot be read.
     *
     * Rules:
     * - int/float values are returned as-is (cast to float).
     * - "211.000"      => 211000.0  (dot = thousands)
     * - "211000"       => 211000.0
     * - "211.000,50"   => 211000.5  (comma = decimal)
     * - "27,93"        => 27.93
     * - "1.234.567,89" => 1234567.89
     * - "1,170,000"    => 1170000.0 (2+ commas, each later group 3 digits = thousands, Excel/English style)
     * - "1,170,000.50" => 1170000.5 (dot after the last comma = decimal)
     * - "" / null / "-" => null
     * - leading/trailing whitespace is ignored ("  1.500 " => 1500.0)
     */
    public static function toFloat(mixed $value): ?float
    {
        if (is_int($value) || is_float($value)) {
            return (float) $value;
        }

        if (! is_string($value)) {
            return null;
        }

        $s = trim($value);
        if ($s === '' || $s === '-' || $s === '+') {
            return null;
        }

        $hasComma = str_contains($s, ',');
        $hasDot = str_contains($s, '.');

        if ($hasComma && self::commaIsThousandsSeparator($s)) {
            // K107: "1,170,000" / "1,170,000.50" => English style, drop the commas.
            $s = str_replace(',', '', $s);
        } elseif ($hasComma && $hasDot) {
            // "1.234.567,89" => drop thousands dots, comma becomes decimal.
            $s = str_replace('.', '', $s);
            $s = str_replace(',', '.', $s);
        } elseif ($hasComma) {
            // "27,93" / "211000,50" => comma is decimal.
            $s = str_replace(',', '.', $s);
        } elseif ($hasDot) {
            // Only dots: "211.000" (thousands) vs "211000.5" (decimal).
            if (self::dotIsThousandsSeparator($s)) {
                $s = str_replace('.', '', $s);
            }
            // else: keep dot as decimal separator.
        }

        return self::validateFloat($s);
    }

    /**
     * Commas are thousands separators only with 2+ commas, a first group of 1-3 digits and every
     * later group exactly 3 digits; an optional ".dd" decimal may follow ("1,170,000.50").
     * A single comma ("27,93", "63,000") stays decimal: that ambiguity is deliberate.
     */
    private static function commaIsThousandsSeparator(string $s): bool
    {
        return (bool) preg_match('/^-?\d{1,3}(,\d{3}){2,}(\.\d+)?$/', $s);
    }

    /**
     * Determine whether dots in a dot-only string group digits in 3s,
     * which means they are thousands separators ("1.234.567").
     * A trailing 1-2 digit group ("1.5", "211000.5") means decimal.
     */
    private static function dotIsThousandsSeparator(string $s): bool
    {
        $parts = explode('.', $s);
        if (count($parts) < 2) {
            return false;
        }

        foreach ($parts as $part) {
            if ($part === '' || ! ctype_digit($part)) {
                return false;
            }
        }

        // Every group after the first must be exactly 3 digits.
        for ($i = 1; $i < count($parts); $i++) {
            if (strlen($parts[$i]) !== 3) {
                return false;
            }
        }

        return true;
    }

    /** Cast through regex so non-numeric strings yield null (not 0.0). */
    private static function validateFloat(string $s): ?float
    {
        if (! preg_match('/^-?[0-9]+(\.[0-9]+)?$/', $s)) {
            return null;
        }

        return (float) $s;
    }
}