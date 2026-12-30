<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Commercial\CommercialAddonState;
use App\Application\Commercial\CommercialBasePlanFamilyDefinition;
use App\Application\Commercial\CommercialCatalogueRecordState;
use App\Application\Commercial\CommercialSubscriptionFamily;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class CommercialBasePlanFamilyDefinitionTest extends TestCase
{
    public function test_family_definition_round_trips_supported_families(): void
    {
        foreach (CommercialSubscriptionFamily::cases() as $family) {
            $definition = CommercialBasePlanFamilyDefinition::fromArray(['family' => $family->value]);

            self::assertSame($family, $definition->family);
            self::assertSame(['family' => $family->value], $definition->toArray());
        }
    }

    public function test_family_definition_rejects_invalid_shape_and_family(): void
    {
        foreach ([['family' => 'customer', 'unexpected' => true], ['family' => 'unsupported']] as $value) {
            try {
                CommercialBasePlanFamilyDefinition::fromArray($value);
                self::fail('An invalid commercial base-plan family definition was accepted.');
            } catch (InvalidArgumentException $exception) {
                self::assertStringContainsString('Commercial base-plan family', $exception->getMessage());
            }
        }
    }

    public function test_catalogue_metadata_is_editable_only_while_draft(): void
    {
        self::assertTrue(CommercialCatalogueRecordState::Draft->allowsMetadataEdit());
        self::assertFalse(CommercialCatalogueRecordState::Active->allowsMetadataEdit());
        self::assertFalse(CommercialCatalogueRecordState::Archived->allowsMetadataEdit());
    }

    public function test_cancelled_and_expired_addons_are_terminal(): void
    {
        self::assertFalse(CommercialAddonState::PendingActivation->isTerminal());
        self::assertFalse(CommercialAddonState::Active->isTerminal());
        self::assertFalse(CommercialAddonState::Suspended->isTerminal());
        self::assertTrue(CommercialAddonState::Cancelled->isTerminal());
        self::assertTrue(CommercialAddonState::Expired->isTerminal());
    }
}
