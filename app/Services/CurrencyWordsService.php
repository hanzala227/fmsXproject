<?php

namespace App\Services;

class CurrencyWordsService
{
    private static array $units = [
        0 => '', 1 => 'One', 2 => 'Two', 3 => 'Three', 4 => 'Four',
        5 => 'Five', 6 => 'Six', 7 => 'Seven', 8 => 'Eight', 9 => 'Nine',
        10 => 'Ten', 11 => 'Eleven', 12 => 'Twelve', 13 => 'Thirteen', 14 => 'Fourteen',
        15 => 'Fifteen', 16 => 'Sixteen', 17 => 'Seventeen', 18 => 'Eighteen', 19 => 'Nineteen'
    ];

    private static array $tens = [
        2 => 'Twenty', 3 => 'Thirty', 4 => 'Forty', 5 => 'Fifty',
        6 => 'Sixty', 7 => 'Seventy', 8 => 'Eighty', 9 => 'Ninety'
    ];

    private static array $scales = [
        1000000000 => 'Billion',
        1000000 => 'Million',
        1000 => 'Thousand',
        100 => 'Hundred'
    ];

    public static function toUSDWords(float|int|string $amount): string
    {
        $amount = round((float) $amount, 2);
        if ($amount < 0) {
            return 'Negative ' . self::toUSDWords(abs($amount));
        }

        $dollars = (int) floor($amount);
        $cents = (int) round(($amount - $dollars) * 100);

        $dollarPart = $dollars === 0 ? 'Zero' : self::convertInteger($dollars);
        $words = 'US Dollar ' . $dollarPart;

        if ($cents > 0) {
            $words .= ' and ' . self::convertInteger($cents) . ' Cents';
        }

        $words .= ' Only';

        return preg_replace('/\s+/', ' ', trim($words));
    }

    private static function convertInteger(int $number): string
    {
        if ($number === 0) {
            return '';
        }

        if ($number < 20) {
            return self::$units[$number];
        }

        if ($number < 100) {
            $ten = (int) floor($number / 10);
            $unit = $number % 10;
            return self::$tens[$ten] . ($unit > 0 ? ' ' . self::$units[$unit] : '');
        }

        foreach (self::$scales as $scale => $label) {
            if ($number >= $scale) {
                $quotient = (int) floor($number / $scale);
                $remainder = $number % $scale;
                $res = self::convertInteger($quotient) . ' ' . $label;
                if ($remainder > 0) {
                    $res .= ' ' . self::convertInteger($remainder);
                }
                return $res;
            }
        }

        return '';
    }
}
