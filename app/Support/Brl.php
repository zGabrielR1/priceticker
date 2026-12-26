<?php

namespace App\Support;

class Brl
{
    public static function format(float|string|null $price): string
    {
        return $price === null ? '—' : 'R$ '.number_format((float) $price, 2, ',', '.');
    }
}
