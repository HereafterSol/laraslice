<?php

namespace LaraSlice\Tests\Feature\Core;

use Illuminate\Support\Facades\Artisan;
use LaraSlice\Support\CommandIndex;
use LaraSlice\Support\CoreCommands;
use LaraSlice\Tests\TestCase;

/**
 * WS3 (debt L10): the twelve core commands each accept
 * `--json` and emit exactly one parseable JSON object.
 * Census denominators are asserted from the live registry,
 * not from the brief's stale numbers.
 */
class CoreCommandsJsonTest extends TestCase
{
    public function test_core_twelve_exist_and_each_accepts_json(): void
    {
        $rows = collect(CommandIndex::collect())->keyBy('name');
        $this->assertCount(12, CoreCommands::CORE);
        foreach (CoreCommands::names() as $name) {
            $this->assertArrayHasKey($name, $rows, "core command {$name} is registered");
            $options = array_column($rows[$name]['options'], 'name');
            $this->assertContains('json', $options, "core command {$name} accepts --json");
        }
    }

    public function test_index_json_flag_emits_parseable_index(): void
    {
        $exit = Artisan::call('slice:index', ['--json' => true]);
        $payload = json_decode(Artisan::output(), true);
        $this->assertSame(0, $exit);
        $this->assertIsArray($payload);
        $this->assertSame($payload['count'], count($payload['commands']));
        $names = array_column($payload['commands'], 'name');
        foreach (CoreCommands::names() as $name) {
            $this->assertContains($name, $names);
        }
    }

    public function test_blueprint_validate_and_plan_json(): void
    {
        $example = dirname(__DIR__, 3).'/blueprints/examples/service-desk.slice.yaml';

        $exit = Artisan::call('slice:blueprint:validate', ['path' => $example, '--json' => true]);
        $payload = json_decode(Artisan::output(), true);
        $this->assertSame(0, $exit);
        $this->assertTrue($payload['valid'] ?? false, Artisan::output());
        $this->assertSame('service_desk', $payload['handle']);

        $exit = Artisan::call('slice:blueprint:plan', ['path' => $example, '--json' => true]);
        $plan = json_decode(Artisan::output(), true);
        $this->assertSame(0, $exit);
        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $plan['plan_hash']);
        $this->assertFalse($plan['conflict']);
    }

    public function test_blueprint_apply_json_refuses_stale_hash_with_coded_error(): void
    {
        $example = dirname(__DIR__, 3).'/blueprints/examples/service-desk.slice.yaml';
        $exit = Artisan::call('slice:blueprint:apply', [
            'path' => $example, '--plan-hash' => str_repeat('0', 64), '--yes' => true, '--json' => true,
        ]);
        $payload = json_decode(Artisan::output(), true);
        $this->assertSame(1, $exit);
        $this->assertFalse($payload['success']);
        $this->assertSame('E_PLAN_HASH_STALE', $payload['error']['code']);
        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $payload['current_plan_hash']);
    }

    public function test_diff_and_rollback_json_coded_errors(): void
    {
        $exit = Artisan::call('slice:diff', ['slice' => 'NoSuchSlice', '--json' => true]);
        $payload = json_decode(Artisan::output(), true);
        $this->assertSame(1, $exit);
        $this->assertSame('E_SLICE_NOT_FOUND', $payload['error']['code']);

        config(['laraslice.ai.apply_journal_path' => sys_get_temp_dir().'/laraslice-empty-journal-'.bin2hex(random_bytes(4)).'.json']);
        $exit = Artisan::call('slice:rollback', ['--json' => true]);
        $payload = json_decode(Artisan::output(), true);
        $this->assertSame(1, $exit);
        $this->assertSame('E_NOTHING_TO_ROLLBACK', $payload['error']['code']);
    }

    public function test_portability_json_flag(): void
    {
        Artisan::call('slice:portability', ['--json' => true]);
        $payload = json_decode(Artisan::output(), true);
        $this->assertIsArray($payload);
        $this->assertArrayHasKey('clean', $payload);
    }
}
