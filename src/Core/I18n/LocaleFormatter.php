<?php

declare(strict_types=1);

namespace LaraSlice\Core\I18n;

use DateTimeInterface;

/**
 * Date / number formatting per locale via ext-intl, with a plain
 * fallback when intl data is missing. Locale → ICU mapping is
 * configurable (ar defaults to ar_AE for the UAE seat, ur to ur_PK).
 */
final class LocaleFormatter
{
    public static function icuLocale(?string $locale = null): string
    {
        $locale = LocaleResolver::normalize($locale ?? app()->getLocale());
        $map = (array) config('laraslice.i18n.icu_locales', []);

        // Native digits by default (Arabic-Indic / Urdu); hosts that
        // prefer Latin digits (common in UAE business UI) override
        // icu_locales to plain ar_AE / ur_PK.
        return (string) ($map[$locale] ?? ['en' => 'en_GB', 'ar' => 'ar_AE-u-nu-arab', 'ur' => 'ur_PK-u-nu-arabext'][$locale] ?? $locale);
    }

    public static function number(int|float $value, ?string $locale = null, int $decimals = 0): string
    {
        if (class_exists(\NumberFormatter::class)) {
            $fmt = new \NumberFormatter(self::icuLocale($locale), \NumberFormatter::DECIMAL);
            $fmt->setAttribute(\NumberFormatter::MIN_FRACTION_DIGITS, $decimals);
            $fmt->setAttribute(\NumberFormatter::MAX_FRACTION_DIGITS, $decimals);
            $out = $fmt->format($value);
            if (is_string($out)) {
                return $out;
            }
        }

        return number_format((float) $value, $decimals);
    }

    public static function percent(int|float $ratio, ?string $locale = null): string
    {
        if (class_exists(\NumberFormatter::class)) {
            $fmt = new \NumberFormatter(self::icuLocale($locale), \NumberFormatter::PERCENT);
            $out = $fmt->format($ratio);
            if (is_string($out)) {
                return $out;
            }
        }

        return self::number($ratio * 100, $locale).'%';
    }

    public static function date(DateTimeInterface $date, ?string $locale = null): string
    {
        if (class_exists(\IntlDateFormatter::class)) {
            $fmt = new \IntlDateFormatter(
                self::icuLocale($locale),
                \IntlDateFormatter::MEDIUM,
                \IntlDateFormatter::NONE,
                $date->getTimezone()->getName()
            );
            $out = $fmt->format($date);
            if (is_string($out) && $out !== '') {
                return $out;
            }
        }

        return $date->format('d M Y');
    }
}
