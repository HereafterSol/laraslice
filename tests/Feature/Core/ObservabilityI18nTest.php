<?php

namespace LaraSlice\Tests\Feature\Core;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use LaraSlice\Core\I18n\LocaleFormatter;
use LaraSlice\Core\I18n\LocaleResolver;
use LaraSlice\Core\Observability\AttributeSanitizer;
use LaraSlice\Core\Observability\Exporters\InMemoryExporter;
use LaraSlice\Core\Observability\Exporters\NullExporter;
use LaraSlice\Core\Observability\Telemetry;
use LaraSlice\Core\Observability\TraceContext;
use LaraSlice\Tests\TestCase;

/** P1: OTel observability contract + i18n en/ar/ur RTL. */
class ObservabilityI18nTest extends TestCase
{
    // ---- TraceContext ----
    public function test_traceparent_round_trip_and_child(): void
    {
        $ctx = TraceContext::parse('00-4bf92f3577b34da6a3ce929d0e0e4736-00f067aa0ba902b7-01');
        $this->assertNotNull($ctx);
        $this->assertTrue($ctx->sampled);
        $child = $ctx->child();
        $this->assertSame($ctx->traceId, $child->traceId);
        $this->assertSame($ctx->spanId, $child->parentSpanId);
        $this->assertNotSame($ctx->spanId, $child->spanId);
        $this->assertMatchesRegularExpression('/^00-[0-9a-f]{32}-[0-9a-f]{16}-01$/', $child->toHeader());
    }

    public function test_invalid_traceparent_rejected(): void
    {
        foreach ([null, '', 'garbage', '00-'.str_repeat('0', 32).'-'.str_repeat('0', 16).'-01',
            '01-4bf92f3577b34da6a3ce929d0e0e4736-00f067aa0ba902b7-01',
            '00-XYZ-00f067aa0ba902b7-01'] as $bad) {
            $this->assertNull(TraceContext::parse($bad), (string) $bad);
        }
    }

    // ---- Privacy gate ----
    public function test_sanitizer_drops_pii_and_secrets_keeps_safe(): void
    {
        $clean = AttributeSanitizer::clean([
            'http.route' => 'overview',
            'http.response.status_code' => 200,
            'user.email' => 'a@b.com',
            'email' => 'a@b.com',
            'name' => 'Some Person',
            'password' => 'hunter2',
            'authorization' => 'Bearer abc',
            'client.ip' => '1.2.3.4',
            'note' => 'contact a@b.com please',
            'blob' => str_repeat('A', 64),
            'nested' => ['x' => 1],
        ]);
        $this->assertSame(['http.route' => 'overview', 'http.response.status_code' => 200], $clean);
    }

    // ---- Telemetry pipeline ----
    public function test_exporter_off_by_default_and_probe(): void
    {
        $telemetry = Telemetry::fromConfig();
        $this->assertInstanceOf(NullExporter::class, $telemetry->exporter());
        $this->assertFalse($telemetry->probe()['export_configured']);
        $this->artisan('laraslice:telemetry:probe', ['--format' => 'json'])
            ->assertExitCode(0);
    }

    public function test_span_metric_log_correlated_in_otlp_batch(): void
    {
        $memory = new InMemoryExporter;
        $t = new Telemetry($memory);
        $t->beginRequest(null, 'req-12345678');
        $t->span('test.op', fn () => 42, ['http.route' => 'x', 'email' => 'a@b.com']);
        $t->counter('test.count', 1);
        $t->histogram('test.duration', 12.5);
        $t->log('info', 'hello', ['email' => 'a@b.com']);
        $this->assertTrue($t->flush());

        $batch = $memory->batches[0];
        $span = $batch['resourceSpans'][0]['scopeSpans'][0]['spans'][0];
        $this->assertSame($t->current()->traceId, $span['traceId']);
        $keys = array_column($span['attributes'], 'key');
        $this->assertContains('http.route', $keys);
        $this->assertNotContains('email', $keys);
        $log = $batch['resourceLogs'][0]['scopeLogs'][0]['logRecords'][0];
        $this->assertSame($t->current()->traceId, $log['traceId']);
        $this->assertCount(2, $batch['resourceMetrics'][0]['scopeMetrics'][0]['metrics']);
        $encoded = json_encode($batch);
        $this->assertStringNotContainsString('a@b.com', $encoded);
    }

    public function test_unsampled_parent_drops_batch(): void
    {
        $memory = new InMemoryExporter;
        $t = new Telemetry($memory);
        $parent = TraceContext::parse('00-4bf92f3577b34da6a3ce929d0e0e4736-00f067aa0ba902b7-00');
        $t->beginRequest($parent, 'req-12345678');
        $t->span('test.op', fn () => null);
        $this->assertTrue($t->flush());
        $this->assertSame([], $memory->batches);
    }

    public function test_otlp_http_exporter_posts_only_when_configured(): void
    {
        Http::fake(['collector.test/*' => Http::response('', 200)]);
        config(['laraslice.observability.exporter' => 'otlp-http',
            'laraslice.observability.endpoint' => 'https://collector.test/v1/traces']);
        $t = Telemetry::fromConfig();
        $t->beginRequest(null, 'req-12345678');
        $t->span('test.op', fn () => null);
        $t->counter('test.runs', 1);
        $t->log('info', 'test log');
        $this->assertTrue($t->flush());
        // Real collectors take one POST per signal, body carrying only its
        // own resource* key; a full /v1/traces endpoint normalises to base.
        foreach (['traces' => 'resourceSpans', 'metrics' => 'resourceMetrics', 'logs' => 'resourceLogs'] as $signal => $key) {
            Http::assertSent(function ($r) use ($signal, $key) {
                $body = json_decode($r->body(), true);

                return $r->url() === 'https://collector.test/v1/'.$signal
                    && array_keys($body) === [$key];
            });
        }
        Http::assertSentCount(3);
    }

    // ---- Middleware ----
    public function test_middleware_correlation_headers_and_locale(): void
    {
        Route::middleware(['web'])->get('/p1-probe', fn () => response(app()->getLocale()));
        $res = $this->withHeaders([
            'traceparent' => '00-4bf92f3577b34da6a3ce929d0e0e4736-00f067aa0ba902b7-01',
            'X-Request-Id' => 'req-abcdef12',
        ])->get('/p1-probe?lang=ar');
        $res->assertOk()->assertSee('ar');
        $res->assertHeader('X-Trace-Id', '4bf92f3577b34da6a3ce929d0e0e4736');
        $res->assertHeader('X-Request-Id', 'req-abcdef12');
        $res->assertHeader('Content-Language', 'ar');
        $this->assertMatchesRegularExpression(
            '/^00-4bf92f3577b34da6a3ce929d0e0e4736-[0-9a-f]{16}-01$/',
            (string) $res->headers->get('traceparent')
        );
    }

    public function test_unknown_locale_falls_back_to_default(): void
    {
        Route::middleware(['web'])->get('/p1-probe2', fn () => response(app()->getLocale()));
        $this->get('/p1-probe2?lang=xx')->assertOk()->assertSee('en');
    }

    // ---- i18n ----
    public function test_direction_and_supported(): void
    {
        $this->assertSame(['en', 'ar', 'ur'], LocaleResolver::supported());
        $this->assertSame('ltr', LocaleResolver::direction('en'));
        $this->assertSame('rtl', LocaleResolver::direction('ar'));
        $this->assertSame('rtl', LocaleResolver::direction('ur_PK'));
    }

    public function test_translation_parity_and_values(): void
    {
        $en = require dirname(__DIR__, 3).'/lang/en/ui.php';
        foreach (['ar', 'ur'] as $locale) {
            $other = require dirname(__DIR__, 3)."/lang/{$locale}/ui.php";
            $this->assertSame(array_keys($en), array_keys($other), $locale);
            foreach ($other as $k => $v) {
                $this->assertNotSame('', trim($v), "{$locale}.{$k}");
                $this->assertNotSame($en[$k], $v, "{$locale}.{$k} untranslated");
            }
        }
        app()->setLocale('ar');
        $this->assertSame('نظرة عامة', trans('laraslice::ui.overview'));
        app()->setLocale('ur');
        $this->assertSame('عملہ', trans('laraslice::ui.staff'));
        $this->assertStringContainsString('3', trans_choice('laraslice::ui.items_count', 3));
    }

    public function test_locale_formatter_number_date_percent(): void
    {
        $en = LocaleFormatter::number(1234567, 'en');
        $this->assertSame('1,234,567', $en);
        $ar = LocaleFormatter::number(1234567, 'ar');
        $this->assertNotSame($en, $ar); // Arabic-Indic digits / grouping
        $date = new \DateTimeImmutable('2026-12-12', new \DateTimeZone('Asia/Karachi'));
        $this->assertStringContainsString('2026', LocaleFormatter::date($date, 'en'));
        $this->assertNotSame('', LocaleFormatter::date($date, 'ur'));
        $this->assertStringContainsString('78', LocaleFormatter::percent(0.78, 'en'));
    }
}
