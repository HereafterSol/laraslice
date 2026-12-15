<?php

declare(strict_types=1);

namespace LaraSlice\Tests\Feature\Blueprint;

use Illuminate\Http\Request;
use LaraSlice\Blueprint\BlueprintLoader;
use LaraSlice\Blueprint\BlueprintStudioController;
use LaraSlice\Blueprint\BlueprintValidator;
use LaraSlice\Tests\TestCase;

/**
 * PHASE 0 — reproductions turned regression tests.
 * Verdicts: studio-review2/PHASE0-CHANGES.md §0.
 *
 * F1a — ?slice=<missing> used to render the service-desk template
 *       under the requested name, and Apply of that source wrote
 *       the ServiceDesks slice. Now: hard 404 + "did you mean".
 * F6  — the shipped Notes manifest was rejected by the blueprint
 *       validator over generator-owned keys (`active`, `namespace`).
 *       The sanitize dialect bridge now strips them pre-validation.
 */
final class Phase0ReproTest extends TestCase
{
    public function test_f1a_missing_slice_is_a_hard_404_never_a_substitution(): void
    {
        $controller = app(BlueprintStudioController::class);
        $method = new \ReflectionMethod($controller, 'buildStudioView');
        $method->setAccessible(true);

        $response = $method->invoke($controller, Request::create('/laraslice/studio?mode=design&slice=DoesNotExist', 'GET'));

        $this->assertSame(404, $response->getStatusCode());
        $this->assertStringContainsString('Slice not found', (string) $response->getContent());
        $this->assertStringNotContainsString('Service Desk', (string) $response->getContent());
    }

    public function test_f1a_not_found_offers_did_you_mean_for_close_names(): void
    {
        $slicesPath = (string) config('laraslice.slices_path');
        if (! is_dir($slicesPath.'/Notes')) {
            mkdir($slicesPath.'/Notes', 0775, true);
        }
        file_put_contents($slicesPath.'/Notes/slice.yaml', "name: Notes\n");

        $controller = app(BlueprintStudioController::class);
        $method = new \ReflectionMethod($controller, 'buildStudioView');
        $method->setAccessible(true);

        $response = $method->invoke($controller, Request::create('/laraslice/studio?mode=design&slice=Notez', 'GET'));
        $this->assertSame(404, $response->getStatusCode());
        $this->assertStringContainsString('Notes', (string) $response->getContent());
    }

    public function test_f6_notes_slice_yaml_now_validates_through_the_engine(): void
    {
        // Inline copy of the shipped Notes manifest shape, including the
        // generator-owned keys (`active`, `namespace`) that F6 is about.
        // No local-machine path: this must run identically in CI.
        $source = <<<'YAML'
name: Notes
title: Notes
version: 1.0.0
description: 'Vertical slice module for Notes'
author: null
active: true
workflow: false
roles: {  }
models:
  -
    handle: note
    table: notes
    root: true
    fields:
      -
        handle: title
        label: Title
        type: string
        required: false
      -
        handle: body
        label: Body
        type: text
        required: false
    relations: {  }
permissions:
  - note.view
  - note.create
  - note.edit
  - note.delete
namespace: App\Slices\Notes
navigation:
  label: Notes
  url: /notes
  icon: package
  order: 50
table_prefix: null
multitenant: false
tenant_key: company_id
YAML;

        $controller = app(BlueprintStudioController::class);
        $response = $controller->blueprintValidate(
            Request::create('/laraslice/studio/blueprint/validate', 'POST', [
                'source' => $source,
                'format' => 'yaml',
            ]),
            app(BlueprintLoader::class),
            app(BlueprintValidator::class),
        );
        $result = json_decode($response->getContent(), true);
        $this->assertTrue($result['valid'], 'Notes manifest should validate after the dialect bridge: '.json_encode($result));
    }

    public function test_f6_validator_still_rejects_unknown_keys_in_hand_authored_blueprints(): void
    {
        $controller = app(BlueprintStudioController::class);
        $response = $controller->blueprintValidate(
            Request::create('/laraslice/studio/blueprint/validate', 'POST', [
                'source' => "schema_version: 1\nname: Probe\nhandle: probe\nbogus_key: 1\nmodels:\n  - handle: probe\n    table: probes\n    root: true\n    fields:\n      - handle: name\n        label: Name\n        type: string\n",
                'format' => 'yaml',
            ]),
            app(BlueprintLoader::class),
            app(BlueprintValidator::class),
        );
        $result = json_decode($response->getContent(), true);
        $this->assertFalse($result['valid']);
    }
}
