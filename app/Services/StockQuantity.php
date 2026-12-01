<?php

namespace App\Services;

use Illuminate\Validation\ValidationException;

/** Exact integer grams for arithmetic; persisted quantities are decimal kilograms. */
class StockQuantity
{
    public static function grams(string|int $quantity): int
    {
        if (! preg_match('/^\d{1,15}(?:\.\d{1,3})?$/D', (string) $quantity)) {
            throw ValidationException::withMessages(['quantity' => 'Use kilograms with up to three decimal places.']);
        }
        $parts = explode('.', (string) $quantity);

        return (int) $parts[0] * 1000 + (int) str_pad($parts[1] ?? '', 3, '0');
    }

    public static function kg(int $grams): string
    {
        return intdiv($grams, 1000).'.'.str_pad((string) ($grams % 1000), 3, '0', STR_PAD_LEFT);
    }
}
