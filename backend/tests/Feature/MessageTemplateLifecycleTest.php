<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Communication\LogicalMessageTemplateState;
use App\Application\Communication\MessageTemplateVariantVersionState;
use PHPUnit\Framework\TestCase;

final class MessageTemplateLifecycleTest extends TestCase
{
    public function test_logical_template_lifecycle_has_only_the_approved_six_transitions(): void
    {
        $allowed = ['draft:active', 'draft:archived', 'active:inactive', 'active:archived',
            'inactive:active', 'inactive:archived'];
        foreach (LogicalMessageTemplateState::cases() as $from) {
            foreach (LogicalMessageTemplateState::cases() as $to) {
                self::assertSame(in_array($from->value.':'.$to->value, $allowed, true), $from->allowsTransitionTo($to));
            }
            self::assertSame($from === LogicalMessageTemplateState::Draft, $from->allowsDraftMetadataEdit());
            self::assertSame($from !== LogicalMessageTemplateState::Archived, $from->allowsVariantChanges());
            self::assertSame($from === LogicalMessageTemplateState::Active, $from->allowsNewRendering());
        }
    }

    public function test_variant_lifecycle_is_independent_and_parent_state_gates_selection_and_rendering(): void
    {
        foreach (LogicalMessageTemplateState::cases() as $template) {
            foreach (MessageTemplateVariantVersionState::cases() as $version) {
                self::assertSame($template !== LogicalMessageTemplateState::Archived
                    && $version === MessageTemplateVariantVersionState::Draft, $version->allowsEdit($template));
                self::assertSame($template !== LogicalMessageTemplateState::Archived
                    && in_array($version, [MessageTemplateVariantVersionState::Draft, MessageTemplateVariantVersionState::Published], true),
                    $version->allowsValidation($template));
                self::assertSame($template !== LogicalMessageTemplateState::Archived
                    && $version === MessageTemplateVariantVersionState::Draft, $version->allowsTransitionTo(
                        MessageTemplateVariantVersionState::Published, $template));
                self::assertSame($template !== LogicalMessageTemplateState::Archived
                    && $version === MessageTemplateVariantVersionState::Draft, $version->allowsTransitionTo(
                        MessageTemplateVariantVersionState::Discarded, $template));
                self::assertSame($template !== LogicalMessageTemplateState::Archived
                    && $version === MessageTemplateVariantVersionState::Published, $version->allowsEffectiveSelection($template));
                self::assertSame($template === LogicalMessageTemplateState::Active
                    && $version === MessageTemplateVariantVersionState::Published, $version->allowsNewRendering($template));
            }
        }
    }
}
