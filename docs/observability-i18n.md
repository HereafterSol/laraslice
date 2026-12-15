# Observability (OTel) + i18n/RTL — P1 contract

Core-first: implemented in LaraSlice, fetched by projects via update.
No third-party SDK dependency; wire shape is OTLP/JSON.

## Observability

- **Correlation spine**: `TelemetryMiddleware` (web+api) honours inbound
  W3C `traceparent` + `X-Request-Id`, emits `traceparent`, `X-Trace-Id`,
  `X-Request-Id` response headers, and puts `trace_id`/`span_id`/
  `request_id` into Laravel log context.
- **Traces**: server span `http.request` (method, route template/name,
  status — never raw URL/query/IP/user-agent/identity);
  `Telemetry::span(name, fn, attrs)` for internal spans; error spans
  carry `error.type` (exception class only, never the message).
- **Metrics**: `Telemetry::counter()` / `histogram()` —
  `http.server.requests`, `http.server.duration`, `http.server.errors`.
- **Logs**: `Telemetry::log(level, message, attrs)` — OTLP log record
  with trace/span ids + Laravel log with correlation context.
- **Privacy**: every attribute passes `AttributeSanitizer` — identity/
  credential/contact keys and email/token/card-like values are dropped
  (not hashed), cardinality capped.
- **Sampling**: parent-based; root ratio `LARASLICE_OTEL_SAMPLE_RATIO`.
- **Export OFF by default**: `LARASLICE_OTEL_EXPORTER=null`.
  Opt-in: `otlp-http` + `LARASLICE_OTEL_ENDPOINT` (+ optional
  `LARASLICE_OTEL_HEADERS=k=v,...`). Endpoint is the collector base
  (`http://host:4318`; a full `.../v1/traces` URL also normalises) —
  the exporter POSTs each signal separately to `/v1/traces|metrics|logs`
  with only that signal's `resource*` key, as real collectors require.
  Local round-trip proof: `tools/otlp-local-collector.py` (strict
  receiver) + app with exporter on. `memory` is for tests/probe.
  A host may rebind `TelemetryExporter` to the official OTel SDK.
- **Probe**: `php artisan laraslice:telemetry:probe --format=json`
  (proves pipeline against in-memory exporter; never hits the real
  endpoint, never prints endpoint/headers).

## i18n / RTL

- Locales **en / ar / ur** (`laraslice.i18n.supported`); ar+ur are RTL.
- Core strings: `lang/{en,ar,ur}/ui.php`, namespace `laraslice::ui.*`,
  key parity test-enforced. Publish/override:
  `php artisan vendor:publish --tag=laraslice-i18n`.
- Resolution: `?lang=` → session → cookie → (opt-in
  `LARASLICE_I18N_ACCEPT_LANGUAGE`) Accept-Language → default.
  Explicit choice persists to session + 1-year cookie.
  `SetLocale` middleware sets app locale + `Content-Language`.
- Layouts emit `lang` + `dir` from `LocaleResolver::direction()`;
  CSS uses **logical properties** (`margin-inline-*`, `inset-inline-*`,
  `text-align:start`) so RTL is a flip, not a second stylesheet.
  `resources/assets/rtl.css` carries icon mirroring, LTR embeds and
  Arabic/Urdu line-height/letter-spacing rules.
- Formatting: `LocaleFormatter::number/percent/date` via ext-intl;
  ICU map configurable (`ar_AE-u-nu-arab`, `ur_PK-u-nu-arabext` native
  digits by default; plain `ar_AE`/`ur_PK` for Latin digits).

## Not yet

- Page-body strings beyond core chrome (per-slice translation files),
  pluralisation beyond `items_count`, Hijri calendar option,
  queue/job + DB span instrumentation, OTLP protobuf/gRPC, tail
  sampling, metrics aggregation backend. See P1 report Left list.
