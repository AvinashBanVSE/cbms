<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Communication\MessageTemplateContract;
use App\Application\Communication\MessageTemplateContractRegistry;
use App\Application\Communication\MessageTemplateField;
use App\Application\Communication\MessageTemplateRenderer;
use App\Application\Communication\MessageTemplateRenderMode;
use App\Application\Communication\RecoveryNoticeEmailEligibility;
use App\Application\Communication\RecoveryNoticePurposeContract;
use App\Application\Communication\RecoveryNoticeSystemPrincipal;
use App\Shared\Identity\CanonicalIdentifier;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class MessageTemplateRendererTest extends TestCase
{
    public function test_recovery_notice_uses_fixed_secret_free_email_only_purpose_content(): void
    {
        $registry = new MessageTemplateContractRegistry;
        RecoveryNoticePurposeContract::register($registry);
        $renderer = new MessageTemplateRenderer($registry);
        $message = $renderer->render(RecoveryNoticePurposeContract::IDENTITY,
            RecoveryNoticePurposeContract::VERSION, RecoveryNoticePurposeContract::CONTENT, [], [], MessageTemplateRenderMode::Live);

        self::assertSame('security.recovery_notice', $message->purpose);
        self::assertSame('email', $message->channel);
        self::assertSame('en', $message->language);
        self::assertSame('Administrative recovery was completed for your account.', $message->content);
        foreach (['OTP', 'password', 'temporary credential', 'recovery proof', 'http://', 'https://'] as $forbidden) {
            self::assertStringNotContainsString($forbidden, $message->content);
        }
        $this->expectException(InvalidArgumentException::class);
        $renderer->validateSource(RecoveryNoticePurposeContract::IDENTITY,
            RecoveryNoticePurposeContract::VERSION, 'Recovery completed. Your temporary password is secret.');
    }

    public function test_recovery_notice_requires_a_current_verified_nonempty_email(): void
    {
        self::assertTrue(RecoveryNoticeEmailEligibility::accepts(true, 'holder@example.test'));
        self::assertFalse(RecoveryNoticeEmailEligibility::accepts(false, 'holder@example.test'));
        self::assertFalse(RecoveryNoticeEmailEligibility::accepts(true, ''));
        self::assertFalse(RecoveryNoticeEmailEligibility::accepts(true, null));
        self::assertFalse(RecoveryNoticeEmailEligibility::accepts(true, ' holder@example.test'));
        self::assertFalse(RecoveryNoticeEmailEligibility::accepts(true, 'holder@example.test '));
        self::assertFalse(RecoveryNoticeEmailEligibility::accepts(true, 'holder example.test'));
        self::assertFalse(RecoveryNoticeEmailEligibility::accepts(true, 'not-an-email'));
    }

    public function test_recovery_notice_capability_inventory_binds_owner_approved_required_delivery_rules(): void
    {
        $inventory = RecoveryNoticePurposeContract::capabilityInventory();

        self::assertSame('security.recovery_completed', $inventory['event']);
        self::assertSame('security.recovery_notice', $inventory['purpose']);
        self::assertSame([
            'identity' => 'security.recovery_notice_resolver',
            'event' => 'security.recovery_completed',
            'context' => 'exact_affected_account_context',
            'policy_version' => 1,
            'purpose' => 'security.recovery_notice',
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
        ], $inventory['system_execution_principal']);
        self::assertTrue($inventory['required']);
        self::assertSame('affected_account', $inventory['recipient']);
        self::assertSame('email', $inventory['eligible_channel']);
        self::assertSame('en', $inventory['language_default']);
        self::assertSame('en', $inventory['language_preferred']);
        self::assertSame([], $inventory['template_fields']);
        self::assertFalse($inventory['ordinary_preferences_may_suppress']);
        self::assertSame([], $inventory['fallback_channels']);
        self::assertTrue($inventory['current_authorization_required']);
        self::assertTrue($inventory['verified_destination_required']);
        self::assertTrue($inventory['independent_consent_or_basis_evaluation_required']);
        self::assertFalse($inventory['consent_required']);
        self::assertSame([
            'identity' => RecoveryNoticePurposeContract::BASIS_IDENTITY,
            'type' => 'required_security_communication',
            'source' => RecoveryNoticePurposeContract::BASIS_SOURCE,
            'applies_only_to' => RecoveryNoticePurposeContract::PURPOSE,
        ], $inventory['approved_purpose_basis']);
        self::assertTrue($inventory['external_consent_or_legal_requirements_remain_independent']);
        self::assertTrue($inventory['provider_qualification_required']);
        self::assertSame('controlled_failure_and_audit', $inventory['missing_destination']);
        self::assertSame('controlled_failure_and_audit', $inventory['delivery_failure']);
        self::assertFalse($inventory['recovery_effect_reversal_on_notice_failure']);
    }

    public function test_recovery_notice_system_principal_rejects_event_context_policy_and_purpose_drift(): void
    {
        $registered = [
            RecoveryNoticePurposeContract::SOURCE_EVENT,
            'customer',
            CanonicalIdentifier::generate(),
            RecoveryNoticePurposeContract::VERSION,
            RecoveryNoticePurposeContract::PURPOSE,
            CanonicalIdentifier::generate(),
            CanonicalIdentifier::generate(),
        ];

        foreach ([
            [0 => 'security.login_succeeded'],
            [1 => 'unit'],
            [3 => RecoveryNoticePurposeContract::VERSION + 1],
            [4 => 'ordinary.notification'],
        ] as $drift) {
            $rejected = false;
            try {
                RecoveryNoticeSystemPrincipal::fromValidatedIntent(...array_replace($registered, $drift));
                self::fail('Unregistered recovery notice execution scope was accepted.');
            } catch (InvalidArgumentException) {
                $rejected = true;
            }
            self::assertSame(true, $rejected);
        }
    }

    public function test_registered_fields_render_without_evaluating_or_disclosing_unused_values(): void
    {
        $renderer = new MessageTemplateRenderer($this->registry());
        $rendered = $renderer->render('security.login_code', 1, 'Code {{code}}. Attempts {{remaining}}.', [
            'code' => '482913', 'remaining' => 0, 'unregistered' => 'must not appear',
        ], ['code', 'remaining'], MessageTemplateRenderMode::Live);

        self::assertSame('Code 482913. Attempts 0.', $rendered->content);
        self::assertSame('security.login_code', $rendered->templateIdentity);
        self::assertSame('credential-proof', $rendered->purpose);
        self::assertStringNotContainsString('must not appear', $rendered->content);
    }

    public function test_dotted_registered_field_placeholders_are_not_misclassified_as_urls(): void
    {
        $registry = new MessageTemplateContractRegistry;
        $registry->register(new MessageTemplateContract('account.security', 1, 'credential-proof', 'email', 'en',
            false, 'plain_text', [new MessageTemplateField('account.name', 'string', true)], 100));
        $rendered = (new MessageTemplateRenderer($registry))->render('account.security', 1,
            'Hello {{account.name}}', ['account.name' => 'Customer'], ['account.name'], MessageTemplateRenderMode::Live);

        self::assertSame('Hello Customer', $rendered->content);
    }

    public function test_missing_optional_values_are_omitted_but_required_fields_cannot_be_removed(): void
    {
        $registry = $this->registry(optionalField: true);
        $renderer = new MessageTemplateRenderer($registry);
        $rendered = $renderer->render('security.login_code', 1, 'Code {{code}} {{greeting}}.', [
            'code' => '482913',
        ], ['code', 'greeting'], MessageTemplateRenderMode::Live);
        self::assertSame('Code 482913 .', $rendered->content);

        $this->expectException(InvalidArgumentException::class);
        $renderer->render('security.login_code', 1, 'Code only.', ['code' => '482913'], ['code'], MessageTemplateRenderMode::Live);
    }

    public function test_unregistered_unauthorized_missing_or_wrong_type_fields_are_denied(): void
    {
        $renderer = new MessageTemplateRenderer($this->registry());
        foreach ([
            fn () => $renderer->render('security.login_code', 1, '{{code}}', ['code' => '482913'], [], MessageTemplateRenderMode::Live),
            fn () => $renderer->render('security.login_code', 1, '{{unknown}}', ['code' => '482913'], ['code'], MessageTemplateRenderMode::Live),
            fn () => $renderer->render('security.login_code', 1, '{{remaining}}', ['code' => '482913', 'remaining' => 'zero'], ['code', 'remaining'], MessageTemplateRenderMode::Live),
            fn () => $renderer->render('security.login_code', 1, '{{code}}', ['remaining' => 0], ['code', 'remaining'], MessageTemplateRenderMode::Live),
        ] as $attempt) {
            try {
                $attempt();
                self::fail('Invalid message content was accepted.');
            } catch (InvalidArgumentException) {
                self::assertTrue(true);
            }
        }
    }

    public function test_sensitive_protected_values_are_never_returned_by_sample_preview(): void
    {
        $renderer = new MessageTemplateRenderer($this->registry());

        $this->expectException(InvalidArgumentException::class);
        $renderer->render('security.login_code', 1, 'Code {{code}}.', ['code' => '482913'], ['code'],
            MessageTemplateRenderMode::SamplePreview);
    }

    public function test_zero_false_and_empty_values_keep_their_registered_semantics(): void
    {
        $registry = new MessageTemplateContractRegistry;
        $registry->register(new MessageTemplateContract('security.status', 1, 'credential-proof', 'sms', 'en', true,
            'plain_text', [
                new MessageTemplateField('remaining', 'integer', true),
                new MessageTemplateField('verified', 'boolean', true),
                new MessageTemplateField('suffix', 'string', false, allowEmpty: true),
            ], 100));
        $rendered = (new MessageTemplateRenderer($registry))->render('security.status', 1,
            'Remaining={{remaining}}; verified={{verified}};{{suffix}}',
            ['remaining' => 0, 'verified' => false, 'suffix' => ''],
            ['remaining', 'verified', 'suffix'], MessageTemplateRenderMode::Live);

        self::assertSame('Remaining=0; verified=false;', $rendered->content);
    }

    public function test_required_empty_values_and_sensitive_ordinary_contracts_are_denied(): void
    {
        $renderer = new MessageTemplateRenderer($this->registry());
        try {
            $renderer->render('security.login_code', 1, 'Code {{code}}.', ['code' => ''], ['code'], MessageTemplateRenderMode::Live);
            self::fail('An empty required value was accepted.');
        } catch (InvalidArgumentException) {
            self::assertTrue(true);
        }

        $this->expectException(InvalidArgumentException::class);
        new MessageTemplateContract('ordinary.message', 1, 'ordinary', 'email', 'en', false, 'plain_text', [
            new MessageTemplateField('secret', 'string', true, true),
        ], 100);
    }

    public function test_human_content_rejects_urls_and_executable_markup_in_source_and_substitutions(): void
    {
        $renderer = new MessageTemplateRenderer($this->registry());
        foreach ([
            fn () => $renderer->render('security.login_code', 1, 'Open https://example.com {{code}}', ['code' => '482913'], ['code'], MessageTemplateRenderMode::Live),
            fn () => $renderer->render('security.login_code', 1, 'Open {{code}}', ['code' => 'https%3A%2F%2Fexample.com'], ['code'], MessageTemplateRenderMode::Live),
            fn () => $renderer->render('security.login_code', 1, 'Open {{code}}', ['code' => 'https&#58;&#47;&#47;example&#46;com'], ['code'], MessageTemplateRenderMode::Live),
            fn () => $renderer->render('security.login_code', 1, 'Open {{code}}', ['code' => base64_encode('https://example.com')], ['code'], MessageTemplateRenderMode::Live),
            fn () => $renderer->render('security.login_code', 1, 'Open {{code}}', [
                'code' => base64_encode(base64_encode('https://example.com')),
            ], ['code'], MessageTemplateRenderMode::Live),
            fn () => $renderer->render('security.login_code', 1, 'Open https：／／example。com {{code}}', ['code' => '482913'], ['code'], MessageTemplateRenderMode::Live),
            fn () => $renderer->render('security.login_code', 1, '<script>{{code}}</script>', ['code' => '482913'], ['code'], MessageTemplateRenderMode::Live),
            fn () => $renderer->render('security.login_code', 1, '{{code}}', ['code' => '<b>482913</b>'], ['code'], MessageTemplateRenderMode::Live),
        ] as $attempt) {
            try {
                $attempt();
                self::fail('Unsafe human-facing content was accepted.');
            } catch (InvalidArgumentException) {
                self::assertTrue(true);
            }
        }
    }

    public function test_content_bound_and_exact_contract_version_are_enforced_without_truncation(): void
    {
        $renderer = new MessageTemplateRenderer($this->registry(maximumBytes: 20));
        foreach ([
            fn () => $renderer->render('security.login_code', 1, '', ['code' => '482913'], ['code'], MessageTemplateRenderMode::Live),
            fn () => $renderer->render('security.login_code', 1, '123456789012345678901', [
                'code' => '482913', 'remaining' => 0,
            ], ['code', 'remaining'], MessageTemplateRenderMode::Live),
            fn () => $renderer->render('security.login_code', 1, '{{code}}', [
                'code' => str_repeat('a', 21), 'remaining' => 0,
            ], ['code', 'remaining'], MessageTemplateRenderMode::Live),
        ] as $attempt) {
            try {
                $attempt();
                self::fail('Over-bound content was accepted or truncated.');
            } catch (InvalidArgumentException) {
                self::assertTrue(true);
            }
        }
    }

    public function test_malformed_template_expressions_are_rejected(): void
    {
        $registry = new MessageTemplateContractRegistry;
        $registry->register(new MessageTemplateContract('ordinary.message', 1, 'ordinary', 'email', 'en', false,
            'plain_text', [new MessageTemplateField('greeting', 'string', false)], 100));

        $this->expectException(InvalidArgumentException::class);
        (new MessageTemplateRenderer($registry))->render('ordinary.message', 1, 'Hello {{greeting', [], [],
            MessageTemplateRenderMode::SamplePreview);
    }

    public function test_invalid_utf8_and_unsupported_rich_content_format_are_rejected(): void
    {
        $renderer = new MessageTemplateRenderer($this->registry());
        try {
            $renderer->render('security.login_code', 1, "\xFF", [
                'code' => '482913', 'remaining' => 0,
            ], ['code', 'remaining'], MessageTemplateRenderMode::Live);
            self::fail('Invalid UTF-8 content was accepted.');
        } catch (InvalidArgumentException) {
            self::assertTrue(true);
        }

        $this->expectException(InvalidArgumentException::class);
        new MessageTemplateContract('security.login_code', 2, 'credential-proof', 'email', 'en', true, 'html', [
            new MessageTemplateField('code', 'string', true, true),
        ], 4096);
    }

    public function test_registry_rejects_duplicate_versions(): void
    {
        $registry = $this->registry();
        $this->expectException(InvalidArgumentException::class);
        $registry->register(new MessageTemplateContract('security.login_code', 1, 'credential-proof', 'email', 'en', true,
            'plain_text', [
                new MessageTemplateField('code', 'string', true, true),
                new MessageTemplateField('remaining', 'integer', false),
            ], 4096));
    }

    public function test_renderer_rejects_an_unregistered_contract_version(): void
    {
        $renderer = new MessageTemplateRenderer($this->registry());
        $this->expectException(InvalidArgumentException::class);
        $renderer->render('security.login_code', 2, 'Code {{code}}.', ['code' => '482913'], ['code'],
            MessageTemplateRenderMode::Live);
    }

    private function registry(bool $optionalField = false, int $maximumBytes = 4096): MessageTemplateContractRegistry
    {
        $registry = new MessageTemplateContractRegistry;
        $fields = [
            new MessageTemplateField('code', 'string', true, true),
            new MessageTemplateField('remaining', 'integer', false),
        ];
        if ($optionalField) {
            $fields[] = new MessageTemplateField('greeting', 'string', false);
        }
        $registry->register(new MessageTemplateContract('security.login_code', 1, 'credential-proof', 'email', 'en', true,
            'plain_text', $fields, $maximumBytes));

        return $registry;
    }
}
