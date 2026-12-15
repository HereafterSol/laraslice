<?php

declare(strict_types=1);

namespace LaraSlice\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use LaraSlice\Core\I18n\LocaleResolver;
use Symfony\Component\HttpFoundation\Response;

/**
 * Applies the resolved locale for the request and persists an
 * explicit ?lang= choice to session + cookie (1 year, same-site lax).
 * Layouts read app()->getLocale() + LocaleResolver::direction().
 */
class SetLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! config('laraslice.i18n.enabled', true)) {
            return $next($request);
        }
        $locale = LocaleResolver::resolve($request);
        app()->setLocale($locale);

        $explicit = $request->query('lang');
        $response = $next($request);
        if (is_string($explicit) && LocaleResolver::isSupported($explicit)) {
            if ($request->hasSession()) {
                $request->session()->put('locale', $locale);
            }
            $response->headers->setCookie(cookie('locale', $locale, 60 * 24 * 365, '/', null, null, false, false, 'lax'));
        }
        $response->headers->set('Content-Language', $locale);

        return $response;
    }
}
