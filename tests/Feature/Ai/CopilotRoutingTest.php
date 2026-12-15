<?php

namespace LaraSlice\Tests\Feature\Ai;

use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use LaraSlice\Core\Ai\AiEngine;
use LaraSlice\Core\Discovery\ManifestRepository;
use LaraSlice\Core\Discovery\SliceManager;
use LaraSlice\Tests\TestCase;

/**
 * Copilot bubble flow test (10 Dec 2026): built-in handlers
 * intercepted nearly everything and answered only the count/fact
 * part of multi-part questions. With a real provider connected,
 * a built-in may only intercept what it can answer COMPLETELY;
 * design/advice, page-explanation and ops-specific questions
 * defer to the provider. Without a provider, the exact built-in
 * fact still beats a generic fallback. A named slice that does
 * not exist gets a plain not-found — never a deflection, never
 * invented fields.
 */
class CopilotRoutingTest extends TestCase
{
    private string $slicePath;

    private ?string $seatScript = null;

    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('tasks', function ($table) {
            $table->id();
            $table->string('heading');
            $table->string('status')->default('open');
            $table->timestamps();
        });
        DB::table('tasks')->insert([['heading' => 'One', 'status' => 'open']]);

        $this->slicePath = config('laraslice.slices_path').DIRECTORY_SEPARATOR.'Tasks';
        @mkdir($this->slicePath, 0755, true);
        ManifestRepository::writeYaml($this->slicePath, [
            'name' => 'Tasks',
            'title' => 'Tasks',
            'version' => '1.0.0',
            'active' => true,
            'domain' => 'Adjudication',
            'tables' => ['tasks'],
            'models' => [[
                'handle' => 'task',
                'table' => 'tasks',
                'root' => true,
                'fields' => [
                    ['handle' => 'heading', 'label' => 'Heading', 'type' => 'string', 'required' => true],
                    ['handle' => 'status', 'label' => 'Status', 'type' => 'string', 'required' => false],
                ],
            ]],
        ]);

        app(SliceManager::class)->discover(true);
        $this->actingAs($this->makeSuperAdmin());
    }

    protected function tearDown(): void
    {
        (new Filesystem)->deleteDirectory($this->slicePath);
        if ($this->seatScript !== null) {
            @unlink($this->seatScript);
        }
        parent::tearDown();
    }

    /** Point the codex seat at a stand-in binary that always replies. */
    private function connectFakeSeat(): void
    {
        $this->seatScript = tempnam(sys_get_temp_dir(), 'fake-seat-');
        file_put_contents($this->seatScript, <<<'SH'
#!/bin/sh
out=""
prev=""
for a in "$@"; do
  if [ "$prev" = "-o" ]; then out="$a"; fi
  prev="$a"
done
cat > /dev/null
if [ -n "$out" ]; then printf 'provider reply' > "$out"; fi
printf 'provider reply'
SH);
        chmod($this->seatScript, 0755);

        config([
            'laraslice.ai.cli_seats.codex.command' => $this->seatScript,
            'laraslice.ai.cli_seats.codex.args' => ['exec'],
        ]);
    }

    public function test_design_question_reaches_the_provider_not_the_inventory(): void
    {
        $this->connectFakeSeat();
        $engine = app(AiEngine::class);

        $response = $engine->chat(
            'I want to build a small library lending module. What slices and fields would you suggest, and why?',
            ['path' => '/laraslice/studio'],
            'codex'
        );

        $this->assertSame('provider', $response['source'] ?? null);
        $this->assertSame('provider reply', $response['reply']);
    }

    public function test_design_question_without_provider_still_gets_built_in_facts(): void
    {
        $engine = app(AiEngine::class);

        $response = $engine->chat('What slices do we have?', ['path' => '/laraslice/studio']);

        $this->assertSame('built-in', $response['source'] ?? null);
        $this->assertStringContainsString('slices** across', $response['reply']);
    }

    public function test_count_plus_page_question_defers_but_pure_count_stays_built_in(): void
    {
        $this->connectFakeSeat();
        $engine = app(AiEngine::class);

        $multi = $engine->chat(
            'How many records are in Tasks right now, and what can I do with them on this screen?',
            ['path' => '/laraslice/studio'],
            'codex'
        );
        $this->assertSame('provider', $multi['source'] ?? null);

        $pure = $engine->chat('How many tasks are there?', ['path' => '/tasks'], 'codex');
        $this->assertSame('built-in', $pure['source'] ?? null);
        $this->assertStringContainsString('There is **1** Task.', $pure['reply']);
    }

    public function test_page_plus_count_on_slice_ui_defers_past_telemetry_handler(): void
    {
        // Live-flow catch (agy run): sliceDataAnswer deferred,
        // then the table-telemetry handler re-intercepted the
        // count half and answered only that. The whole
        // question must reach the provider.
        $this->connectFakeSeat();
        $engine = app(AiEngine::class);

        $response = $engine->chat(
            'What am I looking at on this page, and how many tasks are there?',
            ['path' => '/tasks'],
            'codex'
        );

        $this->assertSame('provider', $response['source'] ?? null);
    }

    public function test_pure_count_on_this_page_stays_built_in(): void
    {
        // "on this page" alone is not explanation intent — a
        // pure count must not defer to a slow provider call.
        $this->connectFakeSeat();
        $engine = app(AiEngine::class);

        $response = $engine->chat('How many tasks are there on this page?', ['path' => '/tasks'], 'codex');

        $this->assertSame('built-in', $response['source'] ?? null);
    }

    public function test_ops_specific_question_defers_to_provider(): void
    {
        $this->connectFakeSeat();
        $engine = app(AiEngine::class);

        $response = $engine->chat(
            'What was the last backup or job status you can see, and where do I check audit integrity?',
            ['path' => '/laraslice/studio'],
            'codex'
        );

        $this->assertSame('provider', $response['source'] ?? null);
    }

    public function test_nonexistent_named_slice_gets_plain_not_found_even_with_provider(): void
    {
        $this->connectFakeSeat();
        $engine = app(AiEngine::class);

        $response = $engine->chat('What fields does the QuantumLedger slice have?', ['path' => '/laraslice/studio'], 'codex');

        $this->assertSame('built-in', $response['source'] ?? null);
        $this->assertStringContainsString('no slice named **QuantumLedger**', $response['reply']);
    }

    public function test_fact_sheet_answers_required_ness_completely(): void
    {
        $engine = app(AiEngine::class);

        $response = $engine->chat('What fields does the Tasks slice have, and which of them are required?', ['path' => '/laraslice/studio']);

        $this->assertSame('built-in', $response['source'] ?? null);
        $this->assertStringContainsString('`heading` (string, required)', $response['reply']);
        $this->assertStringContainsString('`status` (string, optional)', $response['reply']);
        $this->assertStringContainsString('**Required fields:** `heading`', $response['reply']);
    }

    public function test_advice_about_existing_slice_defers_to_provider(): void
    {
        $this->connectFakeSeat();
        $engine = app(AiEngine::class);

        $response = $engine->chat('Which Tasks fields should I make required first, and why?', ['path' => '/laraslice/studio'], 'codex');

        $this->assertSame('provider', $response['source'] ?? null);
    }
}
