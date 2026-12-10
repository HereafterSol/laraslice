<?php

namespace LaraSlice\Tests\Unit\Notifications;

use LaraSlice\Slices\Notifications\Services\NotificationTemplateStore;
use LaraSlice\Tests\TestCase;

/**
 * Template rendering as data (NT-R3): placeholder substitution
 * is exact and deterministic.
 */
class NotificationTemplateStoreTest extends TestCase
{
    public function test_render_substitutes_placeholders(): void
    {
        $this->assertSame('Hello Ada, welcome aboard.',
            NotificationTemplateStore::render('Hello {name}, welcome aboard.', ['name' => 'Ada']));
    }

    public function test_render_repeats_and_leaves_unknown_placeholders(): void
    {
        $this->assertSame('x-x-{missing}',
            NotificationTemplateStore::render('{a}-{a}-{missing}', ['a' => 'x']));
    }

    public function test_render_coerces_scalars_and_ignores_arrays(): void
    {
        $this->assertSame('n=42 ok=1 list={list}',
            NotificationTemplateStore::render('n={n} ok={ok} list={list}', ['n' => 42, 'ok' => true, 'list' => [1]]));
    }

    public function test_config_template_resolves_and_renders(): void
    {
        $rendered = app(NotificationTemplateStore::class)->renderTemplate('welcome', ['name' => 'Ada']);
        $this->assertSame('Welcome, Ada!', $rendered['subject']);
        $this->assertSame('Hello Ada, welcome aboard.', $rendered['body']);
    }
}
