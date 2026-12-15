<?php

namespace LaraSlice\Tests\Feature\Core;

use Illuminate\Support\Facades\Artisan;
use LaraSlice\Tests\TestCase;
use Symfony\Component\Console\Command\Command;

/**
 * Round 2 WS4: --json expansion beyond the core twelve.
 * Census from the live registry (not the brief): every
 * LaraSlice command accepts --json except four named
 * exceptions, each with a reason that would make --json a lie:
 *  - laraslice:mcp      stdio JSON-RPC protocol channel
 *  - slice:wizard       interactive-only prompts
 *  - slice:port         interactive prompts with defaults
 *  - slice:audit-export JSON-lines SIEM stream on STDOUT
 * Tier A = native structured payload; Tier B = generic
 * envelope {success, command, exit_code, output[]}.
 */
class CliJsonExpansionTest extends TestCase
{
    private const EXCEPTIONS = ['laraslice:mcp', 'slice:wizard', 'slice:port', 'slice:audit-export'];

    /** @return array<string, Command> */
    private function ourCommands(): array
    {
        $ours = [];
        foreach (Artisan::all() as $name => $command) {
            if (str_starts_with($command::class, 'LaraSlice\\Commands\\')) {
                $ours[$name] = $command;
            }
        }

        return $ours;
    }

    public function test_json_census_denominator(): void
    {
        $ours = $this->ourCommands();
        // 67 pre-existing commands + slice:deploy (Round 2 WS4).
        $this->assertCount(68, $ours, 'command census changed — update the denominator deliberately');
        $withJson = [];
        foreach ($ours as $name => $command) {
            if ($command->getDefinition()->hasOption('json')) {
                $withJson[] = $name;
            }
        }
        $this->assertCount(64, $withJson, '--json coverage: '.count($withJson).'/'.count($ours));
        foreach (self::EXCEPTIONS as $name) {
            $this->assertArrayHasKey($name, $ours);
            $this->assertNotContains($name, $withJson, "{$name} is a named --json exception");
        }
        $this->assertContains('slice:deploy', $withJson);
    }

    public function test_tier_a_native_payloads(): void
    {
        // slice:list (trait-native) and slice:approvals (was
        // direct --format check) both emit one JSON object.
        $exit = Artisan::call('slice:list', ['--json' => true]);
        $payload = json_decode(Artisan::output(), true);
        $this->assertSame(0, $exit);
        $this->assertTrue($payload['success'] ?? false);
        $this->assertArrayHasKey('slices', $payload);

        $exit = Artisan::call('slice:approvals', ['--json' => true]);
        $payload = json_decode(Artisan::output(), true);
        $this->assertSame(0, $exit);
        $this->assertArrayHasKey('pending', $payload);

        // slice:sbom --json: the CycloneDX object itself.
        $lock = dirname(__DIR__, 3).'/composer.lock';
        $exit = Artisan::call('slice:sbom', ['--path' => $lock, '--json' => true]);
        $payload = json_decode(Artisan::output(), true);
        $this->assertSame(0, $exit);
        $this->assertSame('CycloneDX', $payload['bomFormat'] ?? null);
        $this->assertNotEmpty($payload['components']);

        // Coded error, not prose, on a missing lock.
        $exit = Artisan::call('slice:sbom', ['--path' => '/nonexistent/composer.lock', '--json' => true]);
        $payload = json_decode(Artisan::output(), true);
        $this->assertSame(1, $exit);
        $this->assertSame('E_LOCK_NOT_FOUND', $payload['error']['code'] ?? null);
    }

    public function test_tier_b_envelope_payloads(): void
    {
        // slice:clear + slice:operate health: envelope tier.
        $exit = Artisan::call('slice:clear', ['--json' => true]);
        $payload = json_decode(Artisan::output(), true);
        $this->assertSame(0, $exit, Artisan::output());
        $this->assertTrue($payload['success']);
        $this->assertSame('slice:clear', $payload['command']);
        $this->assertSame(0, $payload['exit_code']);
        $this->assertIsArray($payload['output']);
        $this->assertNotEmpty($payload['output']);

        $exit = Artisan::call('slice:operate', ['action' => 'backups', '--json' => true]);
        $payload = json_decode(Artisan::output(), true);
        $this->assertIsArray($payload, Artisan::output());
        $this->assertSame('slice:operate', $payload['command']);
        $this->assertSame($exit, $payload['exit_code']);
        $this->assertSame($exit === 0, $payload['success']);
    }

    public function test_publish_json_never_prompts(): void
    {
        $exit = Artisan::call('slice:publish', ['--json' => true]);
        $payload = json_decode(Artisan::output(), true);
        $this->assertSame(1, $exit);
        $this->assertFalse($payload['success']);
        $this->assertStringContainsString('requires a slice name or --all', implode("\n", $payload['output']));
    }

    public function test_text_mode_unchanged_for_envelope_command(): void
    {
        $exit = Artisan::call('slice:clear');
        $this->assertSame(0, $exit);
        $this->assertNull(json_decode(trim(Artisan::output()), true), 'text mode must not emit JSON');
    }
}
