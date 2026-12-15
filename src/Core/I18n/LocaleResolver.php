<?php

declare(strict_types=1);

namespace LaraSlice\Core\I18n;

use Illuminate\Http\Request;

/**
 * Locale + direction resolution for core UI.
 *
 * Shipped locales: en (LTR), ar (RTL), ur (RTL). Resolution order:
 * explicit ?lang= → session → cookie → (opt-in) Accept-Language →
 * configured default. Accept-Language is opt-in so existing installs
 * never change language under a user who did not ask.
 * Unknown locales fall back, never error.
 */
final class LocaleResolver
{
    /** @var list<string> */
    public const RTL = ['ar', 'ur', 'fa', 'he', 'ps', 'sd', 'ug', 'yi'];

    /** @return list<string> */
    public static function supported(): array
    {
        $configured = config('laraslice.i18n.supported', ['en', 'ar', 'ur']);

        return array_values(array_filter(array_map(
            fn ($l) => self::normalize((string) $l),
            is_array($configured) ? $configured : ['en', 'ar', 'ur']
        ))) ?: ['en'];
    }

    public static function normalize(string $locale): string
    {
        $locale = strtolower(str_replace('_', '-', trim($locale)));

        return explode('-', $locale)[0] ?? 'en';
    }

    public static function isSupported(string $locale): bool
    {
        return in_array(self::normalize($locale), self::supported(), true);
    }

    public static function direction(?string $locale = null): string
    {
        $locale = self::normalize($locale ?? app()->getLocale());

        return in_array($locale, self::RTL, true) ? 'rtl' : 'ltr';
    }

    public static function isRtl(?string $locale = null): bool
    {
        return self::direction($locale) === 'rtl';
    }

    public static function resolve(Request $request): string
    {
        $candidates = [
            $request->query('lang'),
            $request->hasSession() ? $request->session()->get('locale') : null,
            $request->cookie('locale'),
        ];
        if (config('laraslice.i18n.accept_language', false)) {
            $candidates[] = $request->getPreferredLanguage(self::supported());
        }
        foreach ($candidates as $candidate) {
            if (is_string($candidate) && self::isSupported($candidate)) {
                return self::normalize($candidate);
            }
        }
        $default = (string) config('laraslice.i18n.default', config('app.locale', 'en'));

        return self::isSupported($default) ? self::normalize($default) : 'en';
    }

    /** Native label for switchers (endonym, never translated). */
    public static function label(string $locale): string
    {
        return ['en' => 'English', 'ar' => 'العربية', 'ur' => 'اردو'][self::normalize($locale)]
            ?? strtoupper(self::normalize($locale));
    }
}
