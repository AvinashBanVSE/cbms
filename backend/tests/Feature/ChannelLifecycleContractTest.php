<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Communication\ChannelCatalogueState;
use App\Application\Communication\ChannelContractVersionState;
use PHPUnit\Framework\TestCase;

final class ChannelLifecycleContractTest extends TestCase
{
    public function test_catalogue_state_matrix_has_four_states_and_six_nonself_transitions(): void
    {
        $matrix = [
            ChannelCatalogueState::Draft->value => ['active', 'archived'],
            ChannelCatalogueState::Active->value => ['inactive', 'archived'],
            ChannelCatalogueState::Inactive->value => ['active', 'archived'],
            ChannelCatalogueState::Archived->value => [],
        ];

        self::assertCount(4, ChannelCatalogueState::cases());
        foreach (ChannelCatalogueState::cases() as $state) {
            $allowed = $matrix[$state->value];
            foreach (ChannelCatalogueState::cases() as $next) {
                self::assertSame(in_array($next->value, $allowed, true), $state->allowsTransitionTo($next),
                    $state->value.' -> '.$next->value);
            }
        }
        self::assertSame(6, array_sum(array_map('count', $matrix)));
    }

    public function test_contract_version_matrix_has_only_two_draft_transitions_and_terminal_end_states(): void
    {
        $matrix = [
            ChannelContractVersionState::Draft->value => ['published', 'discarded'],
            ChannelContractVersionState::Published->value => [],
            ChannelContractVersionState::Discarded->value => [],
        ];

        self::assertCount(3, ChannelContractVersionState::cases());
        foreach (ChannelContractVersionState::cases() as $state) {
            $allowed = $matrix[$state->value];
            foreach (ChannelContractVersionState::cases() as $next) {
                self::assertSame(in_array($next->value, $allowed, true), $state->allowsTransitionTo($next),
                    $state->value.' -> '.$next->value);
            }
        }
        self::assertSame(2, array_sum(array_map('count', $matrix)));
    }
}
