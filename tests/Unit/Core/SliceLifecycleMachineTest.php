<?php

declare(strict_types=1);

namespace LaraSlice\Tests\Unit\Core;

use DomainException;
use LaraSlice\Core\Lifecycle\SliceLifecycleMachine;
use PHPUnit\Framework\TestCase;

final class SliceLifecycleMachineTest extends TestCase
{
    public function test_exactly_eight_states_and_only_active_is_live(): void
    {
        $expected = ['planned', 'applying', 'verified', 'active', 'failed', 'disabled', 'uninstalling', 'removed'];
        $this->assertSame($expected, array_keys(SliceLifecycleMachine::STATES));

        foreach ($expected as $state) {
            $this->assertTrue(SliceLifecycleMachine::isValidState($state));
            $this->assertSame($state === 'active', SliceLifecycleMachine::isLive($state), "Live check failed for {$state}");
        }

        $this->assertFalse(SliceLifecycleMachine::isValidState('unknown'));
        $this->assertFalse(SliceLifecycleMachine::isLive('unknown'));
    }

    public function test_valid_install_and_uninstall_transitions_succeed(): void
    {
        // Install path: removed -> planned -> applying -> verified -> active
        SliceLifecycleMachine::assertTransition('removed', 'planned');
        SliceLifecycleMachine::assertTransition('planned', 'applying');
        SliceLifecycleMachine::assertTransition('applying', 'verified');
        SliceLifecycleMachine::assertTransition('verified', 'active');

        // Uninstall path: active -> planned -> uninstalling -> removed
        SliceLifecycleMachine::assertTransition('active', 'planned');
        SliceLifecycleMachine::assertTransition('planned', 'uninstalling');
        SliceLifecycleMachine::assertTransition('uninstalling', 'removed');

        // Direct disable / enable
        SliceLifecycleMachine::assertTransition('active', 'disabled');
        SliceLifecycleMachine::assertTransition('disabled', 'active');
        $this->assertTrue(true);
    }

    public function test_invalid_transitions_are_refused(): void
    {
        $this->assertFalse(SliceLifecycleMachine::canTransition('removed', 'active'));
        $this->assertFalse(SliceLifecycleMachine::canTransition('planned', 'active'));
        $this->assertFalse(SliceLifecycleMachine::canTransition('applying', 'active'));
        $this->assertFalse(SliceLifecycleMachine::canTransition('removed', 'uninstalling'));

        $this->expectException(DomainException::class);
        SliceLifecycleMachine::assertTransition('removed', 'active');
    }
}
