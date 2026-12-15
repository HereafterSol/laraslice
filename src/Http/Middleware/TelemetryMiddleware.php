<?php

declare(strict_types=1);

namespace LaraSlice\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use LaraSlice\Core\Observability\Telemetry;
use LaraSlice\Core\Observability\TraceContext;
use Symfony\Component\HttpFoundation\Response;

/**
 * Server span + correlation for every web/api request.
 *
 * In:  traceparent (W3C) and X-Request-Id are honoured when valid.
 * Out: traceparent, X-Trace-Id, X-Request-Id on the response, and the
 *      same ids in Laravel log context for the request's lifetime.
 * Span attributes are route TEMPLATE + method + status only — never
 * the raw URL, query string, IP, user-agent or user identity.
 * Export stays off unless config opts in (see Telemetry).
 */
class TelemetryMiddleware
{
    public function handle(Request $request, Closure $next): Response
    {
        $telemetry = app(Telemetry::class);
        if (! $telemetry->enabled()) {
            return $next($request);
        }

        $parent = TraceContext::parse($request->headers->get('traceparent'));
        $incomingRequestId = (string) $request->headers->get('X-Request-Id', '');
        $requestId = preg_match('/^[A-Za-z0-9._-]{8,128}$/', $incomingRequestId)
            ? $incomingRequestId
            : (string) Str::uuid();

        $context = $telemetry->beginRequest($parent, $requestId);
        try {
            Log::withContext($telemetry->correlation());
        } catch (\Throwable) {
        }

        $span = $telemetry->startSpan('http.request', [
            'http.request.method' => $request->method(),
        ], 'server');
        $started = microtime(true);

        try {
            $response = $next($request);
        } catch (\Throwable $e) {
            $span->setAttributes(['error.type' => $e::class]);
            $span->end('error');
            $telemetry->counter('http.server.errors', 1, ['http.request.method' => $request->method()]);
            $telemetry->flush();
            throw $e;
        }

        $route = $request->route();
        $span->setAttributes([
            // Route name/template only: bounded cardinality, no ids/PII.
            'http.route' => $route?->getName() ?? ($route?->uri() ?? 'unmatched'),
            'http.response.status_code' => $response->getStatusCode(),
        ]);
        $span->end($response->getStatusCode() >= 500 ? 'error' : 'ok');
        $telemetry->histogram('http.server.duration', (microtime(true) - $started) * 1000, [
            'http.request.method' => $request->method(),
            'http.response.status_code' => $response->getStatusCode(),
        ]);
        $telemetry->counter('http.server.requests', 1, [
            'http.request.method' => $request->method(),
            'http.response.status_code' => $response->getStatusCode(),
        ]);

        $response->headers->set('traceparent', $context->toHeader());
        $response->headers->set('X-Trace-Id', $context->traceId);
        $response->headers->set('X-Request-Id', $requestId);

        $telemetry->flush();

        return $response;
    }
}
