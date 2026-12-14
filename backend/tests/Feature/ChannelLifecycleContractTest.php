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
        self::assertSame([ChannelCatalogueState::Draft], array_values(array_filter(
            ChannelCatalogueState::cases(), static fn (ChannelCatalogueState $state): bool => $state->isInitial(),
        )));
        self::assertSame([ChannelCatalogueState::Archived], array_values(array_filter(
            ChannelCatalogueState::cases(), static fn (ChannelCatalogueState $state): bool => $state->isTerminal(),
        )));
        foreach (ChannelCatalogueState::cases() as $state) {
            self::assertSame($state === ChannelCatalogueState::Draft, $state->allowsMetadataEdit());
            self::assertSame($state !== ChannelCatalogueState::Archived, $state->allowsContractVersionChange());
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
        self::assertSame([ChannelContractVersionState::Draft], array_values(array_filter(
            ChannelContractVersionState::cases(), static fn (ChannelContractVersionState $state): bool => $state->isInitial(),
        )));
        self::assertSame([ChannelContractVersionState::Published, ChannelContractVersionState::Discarded], array_values(array_filter(
            ChannelContractVersionState::cases(), static fn (ChannelContractVersionState $state): bool => $state->isTerminal(),
        )));
        foreach (ChannelContractVersionState::cases() as $state) {
            self::assertSame($state === ChannelContractVersionState::Draft, $state->allowsEdit());
            self::assertSame($state !== ChannelContractVersionState::Discarded, $state->allowsValidation());
            foreach (ChannelCatalogueState::cases() as $channel) {
                self::assertSame($state === ChannelContractVersionState::Draft
                    && $channel !== ChannelCatalogueState::Archived, $state->allowsPublicationUnder($channel),
                    $state->value.' publication under '.$channel->value);
                self::assertSame($state === ChannelContractVersionState::Published
                    && $channel !== ChannelCatalogueState::Archived, $state->isStateEligibleForSelectionBy($channel),
                    $state->value.' selection under '.$channel->value);
                self::assertSame($state === ChannelContractVersionState::Published
                    && $channel === ChannelCatalogueState::Active, $state->satisfiesDispatchStatePredicate($channel),
                    $state->value.' dispatch state under '.$channel->value);
            }
            $allowed = $matrix[$state->value];
            foreach (ChannelContractVersionState::cases() as $next) {
                self::assertSame(in_array($next->value, $allowed, true), $state->allowsTransitionTo($next),
                    $state->value.' -> '.$next->value);
            }
        }
        self::assertSame(2, array_sum(array_map('count', $matrix)));
    }

    public function test_activation_requires_an_eligible_source_state_published_qualified_current_version_and_applicability(): void
    {
        foreach (ChannelCatalogueState::cases() as $state) {
            foreach (ChannelContractVersionState::cases() as $version) {
                foreach ([false, true] as $qualified) {
                    foreach ([false, true] as $applicable) {
                        self::assertSame(
                            in_array($state, [ChannelCatalogueState::Draft, ChannelCatalogueState::Inactive], true)
                                && $version === ChannelContractVersionState::Published
                                && $qualified && $applicable,
                            $state->satisfiesActivationPredicate($version, $qualified, $applicable),
                            $state->value.' version='.$version->value.' qualified='.($qualified ? 'yes' : 'no')
                                .' applicable='.($applicable ? 'yes' : 'no'),
                        );
                    }
                }
            }
        }
    }
}
