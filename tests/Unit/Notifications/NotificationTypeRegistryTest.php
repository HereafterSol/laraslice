<?php

namespace LaraSlice\Tests\Unit\Notifications;

use LaraSlice\Slices\Notifications\Exceptions\NotificationException;
use LaraSlice\Slices\Notifications\Services\NotificationTypeRegistry;
use LaraSlice\Tests\TestCase;

/**
 * The type registry is declared data (NT-R2): shipped types
 * resolve with their channels/templates; unknown types reject.
 */
class NotificationTypeRegistryTest extends TestCase
{
    public function test_shipped_types_resolve(): void
    {
        $this->assertTrue(NotificationTypeRegistry::knows('welcome'));
        $this->assertSame(['inapp', 'mail'], NotificationTypeRegistry::get('welcome')['channels']);
        $this->assertSame(['inapp'], NotificationTypeRegistry::get('inapp.only')['channels']);
        $this->assertSame('security_alert', NotificationTypeRegistry::get('security.alert')['template']);
    }

    public function test_unknown_type_rejected(): void
    {
        $this->assertFalse(NotificationTypeRegistry::knows('nope.type'));
        try {
            NotificationTypeRegistry::get('nope.type');
            $this->fail('expected unknown_type');
        } catch (NotificationException $e) {
            $this->assertSame('notifications.unknown_type', $e->errorCode);
        }
    }

    public function test_registry_defaults_are_immediate_and_enabled(): void
    {
        $this->assertSame('immediate', NotificationTypeRegistry::defaultDelivery('welcome', 'mail'));
        $this->assertTrue(NotificationTypeRegistry::defaultEnabled('welcome', 'mail'));
    }

    public function test_registry_default_override_from_config(): void
    {
        config()->set('laraslice.notifications.types.welcome.defaults', ['mail' => ['delivery' => 'digest', 'enabled' => false]]);
        $this->assertSame('digest', NotificationTypeRegistry::defaultDelivery('welcome', 'mail'));
        $this->assertFalse(NotificationTypeRegistry::defaultEnabled('welcome', 'mail'));
    }
}
