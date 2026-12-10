<?php

declare(strict_types=1);

namespace LaraSlice\Tests\Feature\Core;

use Illuminate\Support\Facades\Route;
use LaraSlice\Tests\TestCase;

/**
 * Decision 14 absence: with the wizard disabled, no Studio
 * routes exist at all.
 */
final class StudioAbsenceTest extends TestCase
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);
        $app['config']->set('laraslice.wizard.enabled', false);
    }

    public function test_studio_routes_are_absent_when_disabled(): void
    {
        $this->assertFalse(Route::has('laraslice.studio'));
        $this->assertFalse(Route::has('laraslice.wizard.generate'));
    }
}
