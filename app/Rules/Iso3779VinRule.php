<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class Iso3779VinRule implements ValidationRule
{
    /**
     * ISO 3779 Transliteration Values for VIN characters.
     */
    private const TRANSLITERATION = [
        'A' => 1, 'B' => 2, 'C' => 3, 'D' => 4, 'E' => 5, 'F' => 6, 'G' => 7, 'H' => 8,
        'J' => 1, 'K' => 2, 'L' => 3, 'M' => 4, 'N' => 5, 'P' => 7, 'R' => 9,
        'S' => 2, 'T' => 3, 'U' => 4, 'V' => 5, 'W' => 6, 'X' => 7, 'Y' => 8, 'Z' => 9,
        '0' => 0, '1' => 1, '2' => 2, '3' => 3, '4' => 4, '5' => 5, '6' => 6, '7' => 7, '8' => 8, '9' => 9
    ];

    /**
     * ISO 3779 Position Weights (1-indexed 1 to 17, weight at position 9 is 0).
     */
    private const WEIGHTS = [8, 7, 6, 5, 4, 3, 2, 10, 0, 9, 8, 7, 6, 5, 4, 3, 2];

    /**
     * Run the validation rule.
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (!is_string($value)) {
            $fail("The {$attribute} must be a valid 17-character VIN string.");
            return;
        }

        $vin = strtoupper(trim($value));

        // 1. Length check: exactly 17 characters
        if (strlen($vin) !== 17) {
            $fail("The {$attribute} must be exactly 17 characters under ISO 3779 standard.");
            return;
        }

        // 2. Disallowed characters check: letters I, O, Q are prohibited
        if (preg_match('/[IOQ]/', $vin)) {
            $fail("The {$attribute} contains prohibited characters (I, O, or Q are excluded from ISO 3779 VINs to prevent confusion with 1 and 0).");
            return;
        }

        // 3. Alphanumeric check
        if (!preg_match('/^[A-HJ-NPR-Z0-9]{17}$/', $vin)) {
            $fail("The {$attribute} must consist only of valid uppercase alphanumeric characters.");
            return;
        }

        // 4. Modulo-11 Weighted Check-Digit calculation (Position 9, 0-indexed index 8)
        $sum = 0;
        for ($i = 0; $i < 17; $i++) {
            $char = $vin[$i];
            $charVal = self::TRANSLITERATION[$char] ?? 0;
            $weight = self::WEIGHTS[$i];
            $sum += ($charVal * $weight);
        }

        $remainder = $sum % 11;
        $expectedCheckDigit = ($remainder === 10) ? 'X' : (string) $remainder;
        $actualCheckDigit = $vin[8];

        if ($actualCheckDigit !== $expectedCheckDigit) {
            $fail("The {$attribute} check-digit at position 9 is invalid (expected '{$expectedCheckDigit}', got '{$actualCheckDigit}'). ISO 3779 verification failed.");
        }
    }
}
