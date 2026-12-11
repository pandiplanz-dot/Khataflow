<?php

namespace App\Support;

class Money
{
    /** Indian digit grouping: 1234567.5 → "₹12,34,567.50". */
    public static function inr(string|float|int $amount): string
    {
        [$whole, $decimals] = explode('.', number_format(abs((float) $amount), 2, '.', ''));
        if (strlen($whole) > 3) {
            $whole = preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', substr($whole, 0, -3)).','.substr($whole, -3);
        }

        return ((float) $amount < 0 ? '-' : '').'₹'.$whole.'.'.$decimals;
    }
}
