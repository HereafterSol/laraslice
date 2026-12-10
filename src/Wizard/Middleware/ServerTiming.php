<?php

declare(strict_types=1);

namespace LaraSlice\Wizard\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Phase 0 item 1(e) — the missing instrument: every Studio
 * response carries a Server-Timing header with the fragment's
 * server-side duration, so per-screen TTFB claims (F12) can be
 * evidenced instead of guessed.
 */
class ServerTiming
{
    public function handle(Request $request, Closure $next): Response
    {
        $start = microtime(true);
        $response = $next($request);
        $durMs = (int) round((microtime(true) - $start) * 1000);
        $existing = $response->headers->get('Server-Timing');
        $response->headers->set('Server-Timing', ($existing ? $existing.', ' : '').'studio;dur='.$durMs);

        return $response;
    }
}
