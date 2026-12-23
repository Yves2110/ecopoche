<?php

use App\Support\Money;

if (! function_exists('money')) {
    function money(float|int|string|null $amount, bool $maskable = true): string
    {
        return Money::format($amount, $maskable);
    }
}

if (! function_exists('money_plain')) {
    function money_plain(float|int|string|null $amount): string
    {
        return Money::format($amount, false);
    }
}

if (! function_exists('devise')) {
    function devise(): string
    {
        return Money::code();
    }
}
