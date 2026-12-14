<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Communication\ProviderConfigurationState;
use PHPUnit\Framework\TestCase;

final class ProviderConfigurationLifecycleTest extends TestCase
{
    public function test_all_provider_configuration_state_transitions_and_terminal_finality(): void
    {
        $allowed = ['draft:active', 'draft:archived', 'active:inactive', 'active:archived', 'inactive:active', 'inactive:archived'];
        foreach (ProviderConfigurationState::cases() as $from) {
            foreach (ProviderConfigurationState::cases() as $to) {
                self::assertSame(in_array($from->value.':'.$to->value, $allowed, true), $from->allowsTransitionTo($to));
            }
            self::assertSame($from === ProviderConfigurationState::Draft, $from->isInitial());
            self::assertSame($from === ProviderConfigurationState::Archived, $from->isTerminal());
            self::assertSame($from === ProviderConfigurationState::Draft, $from->allowsDraftEdit());
            self::assertSame($from !== ProviderConfigurationState::Archived, $from->allowsConfigurationOperation());
        }
    }

    public function test_loss_of_serving_state_fences_new_dispatch_and_preserves_existing_attempt_reconciliation(): void
    {
        foreach (ProviderConfigurationState::cases() as $state) {
            self::assertSame($state === ProviderConfigurationState::Active, $state->allowsNewDispatch());
            self::assertTrue($state->allowsExistingAttemptReconciliation());
        }
        self::assertTrue(ProviderConfigurationState::Active->allowsTransitionTo(ProviderConfigurationState::Inactive));
        self::assertTrue(ProviderConfigurationState::Active->allowsTransitionTo(ProviderConfigurationState::Archived));
        self::assertFalse(ProviderConfigurationState::Archived->allowsTransitionTo(ProviderConfigurationState::Active));
    }
}
