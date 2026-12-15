<?php

namespace LaraSlice\Tests\Feature\Slices;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use LaraSlice\Core\Discovery\SliceManager;
use LaraSlice\Slices\Settings\Models\Setting;
use LaraSlice\Tests\TestCase;

/**
 * Audit V3 (B3): the settings hub save must require an
 * EDIT permission for the section being saved. The old
 * any-of gate [settings.view, settings.smtp.edit] let
 * read-only users — and holders of a different section's
 * edit — write every section.
 */
class SettingsHubWriteGateTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('widget_settings', function (Blueprint $table) {
            $table->id();
            $table->string('threshold');
            $table->timestamps();
        });
        DB::table('widget_settings')->insert(['threshold' => '1', 'created_at' => now(), 'updated_at' => now()]);

        $base = config('laraslice.slices_path');

        $widgetDir = $base.'/WidgetSettings';
        if (! is_dir($widgetDir)) {
            mkdir($widgetDir, 0777, true);
        }
        file_put_contents($widgetDir.'/slice.yaml', <<<'YAML'
name: WidgetSettings
version: 1.0.0
active: true
settings:
- handle: widget
  title: Widget Settings
  bind:
    table: widget_settings
  fields:
  - handle: threshold
    label: Threshold
    type: number
YAML);

        $gadgetDir = $base.'/GadgetSettings';
        if (! is_dir($gadgetDir)) {
            mkdir($gadgetDir, 0777, true);
        }
        file_put_contents($gadgetDir.'/slice.yaml', <<<'YAML'
name: GadgetSettings
version: 1.0.0
active: true
settings:
- handle: gadget
  title: Gadget Settings
  permission: gadget.edit
  fields:
  - handle: mode
    label: Mode
    type: text
YAML);
        app(SliceManager::class)->discover(true);
    }

    private function saveWidget(): TestResponse
    {
        return $this->post('/admin/settings/WidgetSettings:widget', ['threshold' => '99']);
    }

    public function test_view_only_user_cannot_save(): void
    {
        $this->actingAs($this->makeUserWithPermissions(['settings.view']));
        $this->saveWidget()->assertForbidden();
        $this->assertSame('1', DB::table('widget_settings')->first()->threshold);
    }

    public function test_other_sections_edit_does_not_carry(): void
    {
        // settings.smtp.edit was one half of the old any-of gate.
        $this->actingAs($this->makeUserWithPermissions(['settings.smtp.edit', 'settings.smtp.view']));
        $this->saveWidget()->assertForbidden();
        $this->assertSame('1', DB::table('widget_settings')->first()->threshold);
    }

    public function test_hub_wide_edit_can_save(): void
    {
        $this->actingAs($this->makeUserWithPermissions(['settings.edit']));
        $this->saveWidget()->assertRedirect();
        $this->assertSame('99', DB::table('widget_settings')->first()->threshold);
    }

    public function test_owning_slices_edit_can_save(): void
    {
        $this->actingAs($this->makeUserWithPermissions(['widget_settings.edit']));
        $this->saveWidget()->assertRedirect();
        $this->assertSame('99', DB::table('widget_settings')->first()->threshold);
    }

    public function test_declared_section_permission_is_honoured_and_scoped(): void
    {
        $gadgetEditor = $this->makeUserWithPermissions(['gadget.edit']);
        $this->actingAs($gadgetEditor);
        $this->post('/admin/settings/GadgetSettings:gadget', ['mode' => 'turbo'])->assertRedirect();
        $this->assertSame('turbo', Setting::get('gadget.mode'));

        // The same holder cannot write a different section.
        $this->saveWidget()->assertForbidden();
        $this->assertSame('1', DB::table('widget_settings')->first()->threshold);
    }

    public function test_super_admin_still_saves(): void
    {
        $this->actingAs($this->makeSuperAdmin());
        $this->saveWidget()->assertRedirect();
        $this->assertSame('99', DB::table('widget_settings')->first()->threshold);
    }
}
