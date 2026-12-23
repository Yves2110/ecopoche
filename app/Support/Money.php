<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\Auth;

class Money
{
    public const CODES = ['FCFA', 'EUR', 'USD', 'GBP', 'CAD', 'CHF', 'XOF', 'XAF', 'MAD', 'DZD', 'TND', 'NGN', 'GHS'];

    public static function user(): ?User
    {
        $user = Auth::user();

        return $user instanceof User ? $user : null;
    }

    public static function code(?User $user = null): string
    {
        $user ??= self::user();
        $code = strtoupper(trim((string) ($user?->devise ?: 'FCFA')));

        return $code !== '' ? $code : 'FCFA';
    }

    public static function discret(?User $user = null): bool
    {
        $user ??= self::user();

        return (bool) ($user?->mode_discret);
    }

    public static function format(float|int|string|null $amount, bool $maskable = true, ?User $user = null): string
    {
        if ($maskable && self::discret($user)) {
            return '••••';
        }

        return number_format((int) round((float) $amount), 0, ',', "\u{00A0}").' '.self::code($user);
    }
}
