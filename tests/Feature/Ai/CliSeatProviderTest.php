<?php

namespace LaraSlice\Tests\Feature\Ai;

use LaraSlice\Core\Ai\AiEngine;
use LaraSlice\Tests\TestCase;

class CliSeatProviderTest extends TestCase
{
    public function test_cli_seats_are_listed_as_providers(): void
    {
        $providers = collect(app(AiEngine::class)->getProviders())->keyBy('id');

        foreach (['codex', 'agy'] as $seat) {
            $this->assertArrayHasKey($seat, $providers);
            $this->assertContains($providers[$seat]['model'], $providers[$seat]['models']);
        }
    }

    public function test_cli_seat_answers_through_configured_binary(): void
    {
        // A stand-in seat binary: reads the prompt on stdin, writes the
        // reply to the -o file (the codex channel) and echoes to stdout.
        $script = tempnam(sys_get_temp_dir(), 'fake-seat-');
        file_put_contents($script, <<<'SH'
#!/bin/sh
out=""
prev=""
for a in "$@"; do
  if [ "$prev" = "-o" ]; then out="$a"; fi
  prev="$a"
done
cat > /dev/null
if [ -n "$out" ]; then printf 'seat reply' > "$out"; fi
printf 'seat reply'
SH);
        chmod($script, 0755);

        config([
            'laraslice.ai.cli_seats.codex.command' => $script,
            'laraslice.ai.cli_seats.codex.args' => ['exec'],
        ]);

        $engine = app(AiEngine::class);
        $reply = $engine->callCustomProvider('ping', [], ['path' => '/'], 'codex');

        $this->assertSame('seat reply', $reply);
        $this->assertNull($engine->lastProviderError());
        @unlink($script);
    }

    public function test_missing_cli_seat_reports_error_instead_of_silent_null(): void
    {
        config(['laraslice.ai.cli_seats.codex.command' => 'laraslice-no-such-seat-binary']);

        $engine = app(AiEngine::class);
        $reply = $engine->callCustomProvider('ping', [], ['path' => '/'], 'codex');

        $this->assertNull($reply);
        $this->assertStringContainsString('not installed', (string) $engine->lastProviderError());
    }

    public function test_built_in_answers_are_labelled_built_in_not_provider(): void
    {
        $engine = app(AiEngine::class);
        $response = $engine->chat('What slices do we have?', ['path' => '/laraslice/studio']);

        $this->assertTrue($response['success']);
        $this->assertSame('built-in', $response['source'] ?? null);
    }
}
