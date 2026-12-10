<?php

declare(strict_types=1);

namespace LaraSlice\Tests\Feature\Core;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use LaraSlice\Core\Discovery\SliceManager;
use LaraSlice\Core\Metadata\MetadataProjector;
use LaraSlice\Support\SliceCatalogIndex;
use LaraSlice\Support\SliceRelationGraph;
use LaraSlice\Tests\TestCase;
use Symfony\Component\Yaml\Yaml;

final class Phase2StudioSplitAndScaleTest extends TestCase
{
    private string $isolatedSlicesPath = '';

    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);
        $this->isolatedSlicesPath = sys_get_temp_dir().'/laraslice-phase2-split-'.getmypid();
        $app['config']->set('laraslice.slices_path', $this->isolatedSlicesPath);
        $app['config']->set('laraslice.auth.mfa_enabled', false);
    }

    protected function tearDown(): void
    {
        if ($this->isolatedSlicesPath !== '' && is_dir($this->isolatedSlicesPath)) {
            $this->app['files']->deleteDirectory($this->isolatedSlicesPath);
        }
        parent::tearDown();
    }
    public function test_studio_panels_are_split_into_clean_create_and_manage_fragments(): void
    {
        $user = $this->makeSuperAdmin();

        $createResp = $this->actingAs($user)
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->get('/laraslice/studio/panel/create');
        $createResp->assertOk();
        $createHtml = (string) $createResp->getContent();
        $this->assertStringContainsString('id="wizard-panel-create"', $createHtml);
        $this->assertStringNotContainsString('id="wizard-panel-manage"', $createHtml);

        $manageResp = $this->actingAs($user)
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->get('/laraslice/studio/panel/manage');
        $manageResp->assertOk();
        $manageHtml = (string) $manageResp->getContent();
        $this->assertStringContainsString('id="wizard-panel-manage"', $manageHtml);
        $this->assertStringNotContainsString('id="wizard-panel-create"', $manageHtml);

        $innerManage = $this->actingAs($user)
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->get('/laraslice/studio/panel/manage?inner=1');
        $innerManage->assertOk();
        $this->assertStringContainsString('id="wizard-panel-manage"', (string) $innerManage->getContent());
        $this->assertStringNotContainsString('larasliceWizardConfig', (string) $innerManage->getContent());

        $factoryResp = $this->actingAs($user)->get('/laraslice/studio/wizard-factory');
        $factoryResp->assertOk();
        $this->assertStringContainsString('window.larasliceWizard', (string) $factoryResp->getContent());
    }

    public function test_studio_shell_removes_dom_hoisting_and_timeout_hack_and_supports_desktop_collapse(): void
    {
        $shell = (string) file_get_contents(dirname(__DIR__, 3).'/src/Wizard/views/studio-shell.blade.php');
        $this->assertStringNotContainsString('Hoist mode sections', $shell);
        $this->assertStringNotContainsString('setTimeout(() => this.syncWizardTab(), 600)', $shell);
        // Fix pass F-1 (supersedes the Phase 2 assertion that
        // required toggleHostSidebar): the Studio must NOT
        // couple to host-app chrome — it renders in its own
        // dedicated layout, so there is no host sidebar to
        // toggle and exactly one search box.
        $this->assertStringNotContainsString('toggleHostSidebar', $shell);
        $this->assertStringContainsString("@extends('laraslice::studio-layout')", $shell);

        $design = (string) file_get_contents(dirname(__DIR__, 3).'/src/Wizard/views/partials/design-panel.blade.php');
        $this->assertStringNotContainsString('hidden xl:block', $design);
        $this->assertStringNotContainsString('class="xl:hidden rounded-full', $design);

        foreach (['create-panel.blade.php', 'manage-panel.blade.php', 'wizard-panel.blade.php'] as $file) {
            $content = (string) file_get_contents(dirname(__DIR__, 3).'/src/Wizard/views/partials/'.$file);
            $this->assertStringNotContainsString('min-w-[1080px]', $content, $file.' still enforces min-w-[1080px]');
        }
    }

    public function test_catalog_scale_search_invalidation_lazy_detail_and_impact_graph(): void
    {
        $slicesBase = (string) config('laraslice.slices_path');
        foreach ([
            'Customers' => [
                'name' => 'Customers',
                'handle' => 'customer',
                'domain' => 'CRM',
                'active' => true,
                'version' => '1.1.0',
                'fields' => ['email' => ['name' => 'email', 'type' => 'string']],
            ],
            'Invoices' => [
                'name' => 'Invoices',
                'handle' => 'invoice',
                'domain' => 'Billing',
                'active' => true,
                'version' => '1.0.0',
                'composition' => ['depends_on' => [['slice' => 'customers']]],
                'fields' => ['customer_id' => ['name' => 'customer_id', 'type' => 'foreign_id', 'relation' => 'customers']],
                'models' => [[
                    'name' => 'Invoice',
                    'table' => 'invoices',
                    'root' => true,
                    'fields' => [['handle' => 'customer_id', 'type' => 'foreign_id']],
                    'relations' => [['name' => 'customer', 'type' => 'belongsTo', 'related' => 'Customers', 'foreign_key' => 'customer_id']],
                ]],
            ],
        ] as $name => $yaml) {
            $dir = $slicesBase.'/'.$name;
            mkdir($dir, 0777, true);
            file_put_contents($dir.'/slice.yaml', Yaml::dump($yaml, 6, 2));
        }

        $manager = app(SliceManager::class);
        $manager->discover(true);
        SliceCatalogIndex::invalidate();

        $user = $this->makeSuperAdmin();

        // 1. Server-side search + summary
        $searchResp = $this->actingAs($user)->getJson('/laraslice/wizard/slices?summary=1&q=invoice&grouped=1');
        $searchResp->assertOk()->assertJsonPath('success', true);
        $data = $searchResp->json();
        $this->assertSame(1, $data['total']);
        $this->assertSame('Invoices', $data['data'][0]['name']);
        $this->assertNotEmpty($data['groups']);

        // 2. Lazy per-slice detail fetch + impact
        $detailResp = $this->actingAs($user)->getJson('/laraslice/wizard/slices/Invoices');
        $detailResp->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.name', 'Invoices')
            ->assertJsonPath('impact.depends_on_slices.0', 'Customers');

        // 3. Impact graph ("what breaks if I change Customers")
        $impactResp = $this->actingAs($user)->getJson('/laraslice/wizard/slice-impact?slice=Customers');
        $impactResp->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('impact.breaking_risk', 'high')
            ->assertJsonPath('impact.affected_slices.0', 'Invoices');

        // 4. Cache invalidation clears old index version
        $v1 = SliceCatalogIndex::version();
        $manager->clearCache();
        $this->assertGreaterThan($v1, SliceCatalogIndex::version());

        // 5. MetadataProjector search & grouped options
        $freshManager = app(SliceManager::class);
        $freshManager->discover(true);
        $projector = new MetadataProjector($freshManager, false);
        $meta = $projector->index(['q' => 'invoice', 'grouped' => true]);
        $this->assertSame(1, $meta['filtered']);
        $this->assertArrayHasKey('Billing', $meta['groups']);
    }
}
