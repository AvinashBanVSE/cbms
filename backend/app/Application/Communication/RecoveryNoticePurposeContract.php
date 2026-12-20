<?php

declare(strict_types=1);

namespace App\Application\Communication;

use InvalidArgumentException;

/** Fixed developer-owned capability for the Owner-approved recovery notice. */
final class RecoveryNoticePurposeContract
{
    public const IDENTITY = 'security.recovery_notice';

    public const PURPOSE = 'security.recovery_notice';

    public const SOURCE_EVENT = 'security.recovery_completed';

    public const NOT_DISPATCHED_EVENT = 'security.recovery_notice_not_dispatched';

    public const PROVIDER_OUTCOME_EVENT = 'security.recovery_notice_provider_outcome';

    public const VERSION = 1;

    public const CHANNEL = 'email';

    public const LANGUAGE = 'en';

    public const CONTENT = 'Administrative recovery was completed for your account.';

    public const RECIPIENT_BINDING = 'affected_account';

    public const REQUIRED = true;

    public const ORDINARY_PREFERENCES_MAY_SUPPRESS = false;

    public const FALLBACK_CHANNELS = [];

    public const INDEPENDENT_BASIS_REQUIRED = true;

    public const CONSENT_REQUIRED = false;

    public const BASIS_IDENTITY = 'security.required_recovery_communication';

    public const BASIS_SOURCE = 'Group 12 §10.2–10.3 required security communication';

    /** @return array<string,mixed> */
    public static function capabilityInventory(): array
    {
        return [
            'event' => self::SOURCE_EVENT,
            'purpose' => self::PURPOSE,
            'required' => self::REQUIRED,
            'recipient' => self::RECIPIENT_BINDING,
            'eligible_channel' => self::CHANNEL,
            'language_default' => self::LANGUAGE,
            'language_preferred' => self::LANGUAGE,
            'content_format' => 'plain_text',
            'content' => self::CONTENT,
            'template_fields' => [],
            'ordinary_preferences_may_suppress' => self::ORDINARY_PREFERENCES_MAY_SUPPRESS,
            'fallback_channels' => self::FALLBACK_CHANNELS,
            'current_authorization_required' => true,
            'verified_destination_required' => true,
            'independent_consent_or_basis_evaluation_required' => self::INDEPENDENT_BASIS_REQUIRED,
            'consent_required' => self::CONSENT_REQUIRED,
            'approved_purpose_basis' => [
                'identity' => self::BASIS_IDENTITY,
                'type' => 'required_security_communication',
                'source' => self::BASIS_SOURCE,
                'applies_only_to' => self::PURPOSE,
            ],
            'external_consent_or_legal_requirements_remain_independent' => true,
            'system_execution_principal' => [
                'identity' => 'security.recovery_notice_resolver',
                'event' => self::SOURCE_EVENT,
                'context' => 'exact_affected_account_context',
                'policy_version' => self::VERSION,
                'purpose' => self::PURPOSE,
                'data_scope' => ['recovery_intent_id', 'affected_account_id', 'verified_email_eligibility', 'fixed_message',
                    'approved_purpose', 'qualified_email_route_version', 'connection_version', 'credential_generation'],
                'recipient_reference' => 'affected_account_id',
                'capabilities' => ['resolve_candidate', 'recovery_notice_dispatch'],
                'live_dispatch_enabled' => false,
                'owner_approved_narrow_dispatch_scope' => [
                    'capability' => 'recovery_notice_dispatch',
                    'binding' => ['exact_recovery_intent', 'affected_account', 'verified_email', 'approved_purpose',
                        'qualified_route_version', 'connection_version', 'credential_generation'],
                    'current_controls_revalidated_at' => 'immediately_before_dispatch_admission',
                    'live_dispatch_enabled' => false,
                ],
            ],
            'provider_qualification_required' => true,
            'missing_destination' => 'controlled_failure_and_audit',
            'delivery_failure' => 'controlled_failure_and_audit',
            'recovery_effect_reversal_on_notice_failure' => false,
        ];
    }

    public static function register(MessageTemplateContractRegistry $registry): void
    {
        $registry->register(new MessageTemplateContract(self::IDENTITY, self::VERSION, self::PURPOSE,
            self::CHANNEL, self::LANGUAGE, true, 'plain_text', [], 256));
    }

    public static function assertSource(string $identity, string $source): void
    {
        if ($identity === self::IDENTITY && $source !== self::CONTENT) {
            throw new InvalidArgumentException('Recovery notice content violates its protected purpose contract.');
        }
    }
}
