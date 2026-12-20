<?php

declare(strict_types=1);

namespace App\Modules\Core\Support;

use InvalidArgumentException;

final class Money
{
    public const SCALE = 4;

    public static function normalize(string|int|float|null $value, int $scale = self::SCALE): string
    {
        if ($value === null || $value === '') {
            return number_format(0, $scale, '.', '');
        }

        $str = is_float($value) ? sprintf('%.'.($scale + 4).'F', $value) : (string) $value;
        $str = trim($str);

        if (! is_numeric($str)) {
            throw new InvalidArgumentException("Invalid numeric value: {$str}");
        }

        return bcadd($str, '0', $scale);
    }

    public static function add(string|int|float|null $a, string|int|float|null $b, int $scale = self::SCALE): string
    {
        return bcadd(self::normalize($a, $scale + 2), self::normalize($b, $scale + 2), $scale);
    }

    public static function sub(string|int|float|null $a, string|int|float|null $b, int $scale = self::SCALE): string
    {
        return bcsub(self::normalize($a, $scale + 2), self::normalize($b, $scale + 2), $scale);
    }

    public static function mul(string|int|float|null $a, string|int|float|null $b, int $scale = self::SCALE): string
    {
        return bcmul(self::normalize($a, $scale + 4), self::normalize($b, $scale + 4), $scale);
    }

    public static function div(string|int|float|null $a, string|int|float|null $b, int $scale = self::SCALE): string
    {
        $divisor = self::normalize($b, $scale + 4);
        if (bccomp($divisor, '0', $scale + 4) === 0) {
            throw new InvalidArgumentException('Division by zero in Money::div.');
        }

        return bcdiv(self::normalize($a, $scale + 4), $divisor, $scale);
    }

    public static function abs(string|int|float|null $a, int $scale = self::SCALE): string
    {
        $val = self::normalize($a, $scale);

        return str_starts_with($val, '-') ? substr($val, 1) : $val;
    }

    public static function neg(string|int|float|null $a, int $scale = self::SCALE): string
    {
        $val = self::normalize($a, $scale);
        if (bccomp($val, '0', $scale) === 0) {
            return number_format(0, $scale, '.', '');
        }

        return bcmul($val, '-1', $scale);
    }

    public static function cmp(string|int|float|null $a, string|int|float|null $b, int $scale = self::SCALE): int
    {
        return bccomp(self::normalize($a, $scale), self::normalize($b, $scale), $scale);
    }

    public static function eq(string|int|float|null $a, string|int|float|null $b, int $scale = self::SCALE): bool
    {
        return self::cmp($a, $b, $scale) === 0;
    }

    public static function isZero(string|int|float|null $a, int $scale = self::SCALE): bool
    {
        return self::cmp($a, '0', $scale) === 0;
    }

    public static function gt(string|int|float|null $a, string|int|float|null $b, int $scale = self::SCALE): bool
    {
        return self::cmp($a, $b, $scale) > 0;
    }

    public static function gte(string|int|float|null $a, string|int|float|null $b, int $scale = self::SCALE): bool
    {
        return self::cmp($a, $b, $scale) >= 0;
    }

    public static function lt(string|int|float|null $a, string|int|float|null $b, int $scale = self::SCALE): bool
    {
        return self::cmp($a, $b, $scale) < 0;
    }

    public static function round2(string|int|float|null $value): string
    {
        return number_format((float) self::normalize($value, 4), 2, '.', '');
    }

    public static function format(string|int|float|null $value, string $currency = 'KES'): string
    {
        $num = (float) self::normalize($value, 4);

        return trim($currency.' '.number_format($num, 2));
    }
}
