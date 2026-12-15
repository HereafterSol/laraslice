<?php

declare(strict_types=1);

namespace LaraSlice\Tests\Feature\Generator;

use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Cache;
use LaraSlice\Tests\TestCase;

/**
 * Phase 1 item 5: staged generate progress.
 */
final class GenerateProgressTest extends TestCase
{
    protected function tearDown(): void
    {
        (new Filesystem)->deleteDirectory(config('laraslice.slices_path'));
        parent::tearDown();
    }

    public function test_generate_records_stage_progress_and_endpoint_reports_it(): void
    {
        $payload = [
            'projectName' => 'Progressnote', 'namespace' => 'App\\Slices',
            'fields' => [['name' => 'title', 'label' => 'Title', 'type' => 'string', 'required' => true]],
            'progress_id' => 'gen-test-1234',
        ];
        $response = $this->actingAs($this->makeSuperAdmin())->withSession(['mfa_verified_at' => now()->timestamp])
            ->postJson('/laraslice/wizard/generate', $payload);
        $response->assertOk()->assertJsonPath('success', true);

        $cached = Cache::get('laraslice:generate-progress:gen-test-1234');
        $this->assertSame('done', $cached['stage'] ?? null);

        $poll = $this->actingAs($this->makeSuperAdmin())->withSession(['mfa_verified_at' => now()->timestamp])
            ->getJson('/laraslice/wizard/generate-progress?id=gen-test-1234');
        $poll->assertOk()->assertJsonPath('stage', 'done');

        $bad = $this->actingAs($this->makeSuperAdmin())->withSession(['mfa_verified_at' => now()->timestamp])
            ->getJson('/laraslice/wizard/generate-progress?id=x');
        $bad->assertStatus(422);
    }

    /** B5 remainder: domain-suite generate publishes staged progress too. */
    public function test_domain_suite_generate_records_stage_progress(): void
    {
        $payload = [
            'domain' => 'Library',
            'slices' => ['Book', 'Member'],
            'namespace' => 'App\\Slices',
            'sliceSchemas' => [
                'Book' => ['fields' => [['name' => 'title', 'label' => 'Title', 'type' => 'string', 'required' => true]]],
                'Member' => ['fields' => [['name' => 'name', 'label' => 'Name', 'type' => 'string', 'required' => true]]],
            ],
            'progress_id' => 'gen-domain-1234',
        ];
        $response = $this->actingAs($this->makeSuperAdmin())->withSession(['mfa_verified_at' => now()->timestamp])
            ->postJson('/laraslice/wizard/domain-suite', $payload);
        $response->assertOk()->assertJsonPath('success', true);

        $cached = Cache::get('laraslice:generate-progress:gen-domain-1234');
        $this->assertSame('done', $cached['stage'] ?? null);
        $this->assertStringContainsString('2 slice(s)', (string) ($cached['label'] ?? ''));

        $poll = $this->actingAs($this->makeSuperAdmin())->withSession(['mfa_verified_at' => now()->timestamp])
            ->getJson('/laraslice/wizard/generate-progress?id=gen-domain-1234');
        $poll->assertOk()->assertJsonPath('stage', 'done');
    }
}
