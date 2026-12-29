<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Authorization\AuthorityChangeGuard;
use App\Application\Communication\LogicalMessageTemplateState;
use App\Application\Communication\MessageTemplateCatalogueStore;
use App\Application\Communication\MessageTemplateContract;
use App\Application\Communication\MessageTemplateContractRegistry;
use App\Application\Communication\MessageTemplateField;
use App\Application\Communication\MessageTemplateLifecycleEvidenceResolver;
use App\Application\Communication\MessageTemplateVariantCatalogueStore;
use App\Shared\Identity\CanonicalIdentifier;
use App\Shared\Security\SecurityChangeFence;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\TestCase;

final class MessageTemplateCataloguePersistenceTest extends TestCase implements AuthorityChangeGuard
{
    use DatabaseTransactions;

    /** @var list<string> */
    private array $operations = [];

    private bool $denyWrites = false;

    public function verify(string $operation, ?CanonicalIdentifier $actor, array $before, array $after, string $reason): void
    {
        self::assertNotNull($actor);
        self::assertNotSame('', trim($reason));
        SecurityChangeFence::assertHeld();
        if ($this->denyWrites && $operation !== 'message_templates.view_history') {
            throw new InvalidArgumentException('Fixture authority denied.');
        }
        $this->operations[] = $operation;
    }

    public function test_template_metadata_uses_stable_identity_draft_only_edits_and_append_only_history(): void
    {
        $store = new MessageTemplateCatalogueStore($this, $this->evidenceResolver());
        $actor = CanonicalIdentifier::generate();
        $template = $store->register('auth', 'credential.setup', 'Credential setup', 'Initial setup message',
            ['purpose' => 'credential.setup', 'module' => 'accounts'], $actor, 'register protected-purpose template');
        self::assertSame(LogicalMessageTemplateState::Draft->value,
            DB::table('communication_message_templates')->where('id', $template->value)->value('state'));
        self::assertSame(2, $store->editDraft($template, 1, 'Account setup', 'Initial account credential setup',
            ['purpose' => 'credential.setup', 'module' => 'accounts'], $actor, 'clarify template name'));
        self::assertSame(['message_templates.register', 'message_templates.edit_draft'], $this->operations);
        $history = $store->history($template, $actor, 'review template history');
        self::assertCount(2, $history);
        self::assertSame('registered', $history[0]['action']);
        self::assertSame('edited', $history[1]['action']);
        self::assertSame('auth', $history[0]['snapshot']['namespace']);
        self::assertSame('credential.setup', $history[1]['snapshot']['code']);
    }

    public function test_activation_requires_current_evidence_and_lifecycle_is_terminal_after_archive(): void
    {
        $store = new MessageTemplateCatalogueStore($this, $this->evidenceResolver());
        $actor = CanonicalIdentifier::generate();
        $template = $store->register('security', 'login.notice', 'Login notice', 'A sign-in notification',
            ['purpose' => 'session.security'], $actor, 'register login notice');
        self::assertSame(2, $store->transition($template, 1, LogicalMessageTemplateState::Active, $actor,
            'activate reviewed template'));
        self::assertSame(LogicalMessageTemplateState::Active->value,
            DB::table('communication_message_templates')->where('id', $template->value)->value('state'));
        $activation = json_decode((string) DB::table('communication_message_template_history')->where('template_id', $template->value)
            ->where('action', 'activated')->value('snapshot'), true, flags: JSON_THROW_ON_ERROR);
        self::assertSame($activation['lifecycle_evidence']['applicability']['reference'], $activation['applicability_reference']);
        self::assertSame('valid', $activation['lifecycle_evidence']['validation']['result']);
        self::assertNotContains('Recovery Notice delivery and attempt records are not bound to message templates in the current model',
            $activation['lifecycle_evidence']['impact_review']['limitations']);
        self::assertSame(3, $store->transition($template, 2, LogicalMessageTemplateState::Inactive, $actor,
            'stop new selection'));
        self::assertSame(4, $store->transition($template, 3, LogicalMessageTemplateState::Archived, $actor,
            'archive after impact review'));
        self::assertSame(LogicalMessageTemplateState::Archived->value,
            DB::table('communication_message_templates')->where('id', $template->value)->value('state'));
        self::assertSame(4, DB::table('communication_message_template_history')->where('template_id', $template->value)->count());
        $this->expectException(InvalidArgumentException::class);
        $store->transition($template, 4, LogicalMessageTemplateState::Active, $actor, 'attempt resurrection');
    }

    public function test_authorization_denial_rolls_back_template_write_and_database_rejects_bypass(): void
    {
        $store = new MessageTemplateCatalogueStore($this, $this->evidenceResolver());
        $actor = CanonicalIdentifier::generate();
        $this->denyWrites = true;
        try {
            $store->register('auth', 'recovery.notice', 'Recovery notice', 'A recovery message',
                ['purpose' => 'account.recovery'], $actor, 'denied registration');
            self::fail('Denied registration was accepted.');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('Fixture authority denied.', $exception->getMessage());
        }
        self::assertSame(0, DB::table('communication_message_templates')->count());
        $this->denyWrites = false;
        $template = $store->register('auth', 'recovery.notice', 'Recovery notice', 'A recovery message',
            ['purpose' => 'account.recovery'], $actor, 'register after denial');

        $this->expectException(QueryException::class);
        DB::table('communication_message_templates')->where('id', $template->value)->update(['state' => 'active', 'revision' => 2]);
    }

    public function test_nested_secret_metadata_and_duplicate_identity_are_rejected(): void
    {
        $store = new MessageTemplateCatalogueStore($this, $this->evidenceResolver());
        $actor = CanonicalIdentifier::generate();
        try {
            $store->register('auth', 'otp', 'OTP', 'Authentication code',
                ['content' => ['nested' => ['password' => 'must not persist']]], $actor, 'register OTP');
            self::fail('Nested secret metadata was accepted.');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('Message template applicability is invalid.', $exception->getMessage());
        }
        $store->register('auth', 'otp', 'OTP', 'Authentication code', ['purpose' => 'login.otp'], $actor, 'register OTP');
        $this->expectException(InvalidArgumentException::class);
        $store->register('auth', 'otp', 'Duplicate OTP', 'Duplicate identity', ['purpose' => 'login.otp'],
            $actor, 'duplicate identity');
    }

    public function test_variant_version_draft_edit_and_discard_are_revisioned_and_audited(): void
    {
        $actor = CanonicalIdentifier::generate();
        $template = $this->registerTemplate($actor, 'variant lifecycle parent');
        $store = $this->variantStore();
        $version = $store->createDraft($template, 'email', 'en', ['purpose' => 'account.security'],
            'account.security', 1, 'Hello {{account.name}}', $actor, 'create English security variant');

        self::assertSame('draft', DB::table('communication_message_template_variant_versions')
            ->where('id', $version->value)->value('state'));
        self::assertSame(2, $store->editDraft($version, 1, 'account.security', 1,
            'Welcome {{account.name}}', $actor, 'clarify account greeting'));
        self::assertSame(3, $store->discardDraft($version, 2, $actor, 'discard obsolete draft'));
        $history = $store->history($version, $actor, 'review variant version history');
        self::assertCount(3, $history);
        self::assertSame(['created', 'edited', 'discarded'], array_column($history, 'action'));
        self::assertSame('discarded', DB::table('communication_message_template_variant_versions')
            ->where('id', $version->value)->value('state'));

        $this->expectException(InvalidArgumentException::class);
        $store->editDraft($version, 3, 'account.security', 1, 'Late edit {{account.name}}',
            $actor, 'edit terminal version');
    }

    public function test_variant_drafts_require_exact_contract_and_safe_source_and_have_stable_identity(): void
    {
        $actor = CanonicalIdentifier::generate();
        $template = $this->registerTemplate($actor, 'safe variant parent');
        $store = $this->variantStore();
        try {
            $store->createDraft($template, 'sms', 'en', ['purpose' => 'account.security'],
                'account.security', 1, 'Hello {{account.name}}', $actor, 'wrong channel contract');
            self::fail('A mismatched channel contract was accepted.');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('Message template variant contract is incompatible.', $exception->getMessage());
        }
        foreach (['Visit https://example.test', 'Hello {{unregistered.field}}', 'Hello {{account.name'] as $unsafe) {
            try {
                $store->createDraft($template, 'email', 'en', ['purpose' => 'account.security'],
                    'account.security', 1, $unsafe, $actor, 'reject invalid source');
                self::fail('Unsafe or invalid message source was accepted.');
            } catch (InvalidArgumentException) {
                self::assertSame(0, DB::table('communication_message_template_variants')->count());
            }
        }
        try {
            $store->createDraft($template, 'email', 'en', ['nested' => ['password' => 'secret']],
                'account.security', 1, 'Hello {{account.name}}', $actor, 'reject protected context');
            self::fail('Protected context metadata was accepted.');
        } catch (InvalidArgumentException) {
            self::assertSame(0, DB::table('communication_message_template_variants')->count());
        }
        $store->createDraft($template, 'email', 'en', ['purpose' => 'account.security'],
            'account.security', 1, 'Hello {{account.name}}', $actor, 'create valid variant');
        $this->expectException(InvalidArgumentException::class);
        $store->createDraft($template, 'email', 'en', ['purpose' => 'account.security'],
            'account.security', 1, 'Hello {{account.name}}', $actor, 'duplicate stable variant');
    }

    public function test_variant_publication_and_effective_selection_require_fresh_evidence_and_preserve_versions(): void
    {
        $actor = CanonicalIdentifier::generate();
        $template = $this->registerTemplate($actor, 'publishable variant parent');
        $store = $this->variantStore();
        $first = $store->createDraft($template, 'email', 'en', ['purpose' => 'account.security'],
            'account.security', 1, 'Hello {{account.name}}', $actor, 'create first version');
        try {
            $store->publishDraft($first, 2, $actor, 'stale publication');
            self::fail('A stale variant revision was published.');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('Message template variant transition is unavailable or stale.', $exception->getMessage());
        }
        self::assertSame(2, $store->publishDraft($first, 1, $actor, 'publish reviewed first version'));
        self::assertSame('published', DB::table('communication_message_template_variant_versions')
            ->where('id', $first->value)->value('state'));
        self::assertSame(1, $store->selectEffectiveVersion($first, 2, 0, $actor, 'select first effective version'));
        self::assertSame($first->value, DB::table('communication_message_template_effective_versions')
            ->where('variant_id', DB::table('communication_message_template_variant_versions')
                ->where('id', $first->value)->value('variant_id'))->value('version_id'));

        $second = $store->createDraft($template, 'email', 'en', ['purpose' => 'account.security'],
            'account.security', 1, 'Welcome {{account.name}}', $actor, 'create replacement version');
        self::assertSame(2, (int) DB::table('communication_message_template_variant_versions')
            ->where('id', $second->value)->value('version'));
        self::assertSame(2, $store->publishDraft($second, 1, $actor, 'publish replacement version'));
        self::assertSame(2, $store->selectEffectiveVersion($second, 2, 1, $actor, 'select replacement version'));
        self::assertSame('published', DB::table('communication_message_template_variant_versions')
            ->where('id', $first->value)->value('state'));
        self::assertSame($second->value, DB::table('communication_message_template_effective_versions')
            ->where('variant_id', DB::table('communication_message_template_variant_versions')
                ->where('id', $second->value)->value('variant_id'))->value('version_id'));
        self::assertSame(2, DB::table('communication_message_template_effective_version_history')->count());
        self::assertSame(['created', 'published', 'selected', 'replaced'], array_column($store->history($first, $actor,
            'review first version history'), 'action'));
        self::assertSame(['created', 'published', 'selected'], array_column($store->history($second, $actor,
            'review replacement version history'), 'action'));
    }

    public function test_effective_variant_selection_rejects_stale_or_direct_database_updates(): void
    {
        $actor = CanonicalIdentifier::generate();
        $template = $this->registerTemplate($actor, 'guarded effective parent');
        $store = $this->variantStore();
        $version = $store->createDraft($template, 'email', 'en', ['purpose' => 'account.security'],
            'account.security', 1, 'Hello {{account.name}}', $actor, 'create guarded effective draft');
        $store->publishDraft($version, 1, $actor, 'publish guarded draft');
        try {
            $store->selectEffectiveVersion($version, 2, 1, $actor, 'stale first selection');
            self::fail('A selection with a stale generation was accepted.');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('Effective message template version selection is stale.', $exception->getMessage());
        }
        $store->selectEffectiveVersion($version, 2, 0, $actor, 'select guarded draft');
        try {
            DB::transaction(fn () => DB::table('communication_message_template_effective_versions')
                ->where('version_id', $version->value)->update(['generation' => 9]), attempts: 1);
            self::fail('An unrecorded effective selection update was accepted.');
        } catch (QueryException) {
            self::assertSame(1, (int) DB::table('communication_message_template_effective_versions')
                ->where('version_id', $version->value)->value('generation'));
        }
    }

    public function test_variant_database_guards_reject_unrecorded_mutation_and_archived_parent_writes(): void
    {
        $actor = CanonicalIdentifier::generate();
        $template = $this->registerTemplate($actor, 'guarded variant parent');
        $store = $this->variantStore();
        $version = $store->createDraft($template, 'email', 'en', ['purpose' => 'account.security'],
            'account.security', 1, 'Hello {{account.name}}', $actor, 'create guarded variant');
        try {
            DB::transaction(fn () => DB::table('communication_message_template_variant_versions')
                ->where('id', $version->value)->update(['source' => 'Direct unrecorded change']), attempts: 1);
            self::fail('Unrecorded variant content mutation was accepted.');
        } catch (QueryException) {
            self::assertSame('Hello {{account.name}}', DB::table('communication_message_template_variant_versions')
                ->where('id', $version->value)->value('source'));
        }
        $templateStore = new MessageTemplateCatalogueStore($this, $this->evidenceResolver());
        $templateStore->transition($template, 1, LogicalMessageTemplateState::Archived, $actor,
            'archive parent for boundary test');
        $this->expectException(InvalidArgumentException::class);
        $store->editDraft($version, 1, 'account.security', 1, 'After archive {{account.name}}',
            $actor, 'attempt edit under archived parent');
    }

    public function test_variant_authority_denial_leaves_no_variant_or_version_records(): void
    {
        $actor = CanonicalIdentifier::generate();
        $template = $this->registerTemplate($actor, 'denied variant parent');
        $store = $this->variantStore();
        $this->denyWrites = true;
        try {
            $store->createDraft($template, 'email', 'en', ['purpose' => 'account.security'],
                'account.security', 1, 'Hello {{account.name}}', $actor, 'denied variant create');
            self::fail('Unauthorized variant creation was accepted.');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('Fixture authority denied.', $exception->getMessage());
        }
        self::assertSame(0, DB::table('communication_message_template_variants')->count());
        self::assertSame(0, DB::table('communication_message_template_variant_versions')->count());
    }

    public function test_template_lifecycle_evidence_resolves_current_template_and_variant_bindings(): void
    {
        $actor = CanonicalIdentifier::generate();
        $template = $this->registerTemplate($actor, 'resolve lifecycle evidence');
        $store = $this->variantStore();
        $version = $store->createDraft($template, 'email', 'en', ['purpose' => 'account.security'],
            'account.security', 1, 'Hello {{account.name}}', $actor, 'create evidence variant');
        self::assertSame(2, $store->publishDraft($version, 1, $actor, 'publish evidence variant'));
        self::assertSame(1, $store->selectEffectiveVersion($version, 2, 0, $actor,
            'select evidence variant'));

        $templateRow = (array) DB::table('communication_message_templates')->where('id', $template->value)
            ->first(['id', 'applicability', 'state', 'revision']);
        $variantId = (string) DB::table('communication_message_template_variant_versions')->where('id', $version->value)
            ->value('variant_id');
        $variantRow = (array) DB::table('communication_message_template_variants')->where('id', $variantId)
            ->first(['id', 'template_id', 'channel', 'language', 'applicability']);
        $versionRow = (array) DB::table('communication_message_template_variant_versions')->where('id', $version->value)
            ->first(['id', 'variant_id', 'version', 'revision', 'state', 'contract_identity', 'contract_version', 'source']);
        $templateRow['revision'] = (int) $templateRow['revision'];
        $versionRow['version'] = (int) $versionRow['version'];
        $versionRow['revision'] = (int) $versionRow['revision'];
        $versionRow['contract_version'] = (int) $versionRow['contract_version'];

        $resolver = $this->evidenceResolver();
        $templateEvidence = $resolver->forTemplate($templateRow, true);
        self::assertTrue($resolver->resolveTemplate($templateEvidence, $template->value, true, 1));
        $templateEvidence['validation']['result'] = 'tampered';
        self::assertFalse($resolver->resolveTemplate($templateEvidence, $template->value, true, 1));

        $variantEvidence = $resolver->forVariant($templateRow, $variantRow, $versionRow, 1);
        self::assertTrue($resolver->assertVariant($variantEvidence, $templateRow, $variantRow, $versionRow, 1));
        self::assertTrue($resolver->resolveVariant($variantEvidence, $template->value, $variantId,
            $version->value, 2, 1));
        $variantEvidence['impact_review']['scope'][] = 'tampered';
        self::assertFalse($resolver->resolveVariant($variantEvidence, $template->value, $variantId,
            $version->value, 2, 1));
    }

    private function registerTemplate(CanonicalIdentifier $actor, string $reason): CanonicalIdentifier
    {
        return (new MessageTemplateCatalogueStore($this, $this->evidenceResolver()))->register('security', 'account.notice',
            'Account notice', 'Security account notice', ['purpose' => 'account.security'], $actor, $reason);
    }

    private function variantStore(): MessageTemplateVariantCatalogueStore
    {
        $contracts = $this->contracts();

        return new MessageTemplateVariantCatalogueStore($this, $contracts);
    }

    private function evidenceResolver(): MessageTemplateLifecycleEvidenceResolver
    {
        return new MessageTemplateLifecycleEvidenceResolver($this->contracts());
    }

    private function contracts(): MessageTemplateContractRegistry
    {
        $contracts = new MessageTemplateContractRegistry;
        foreach (['account.security', 'session.security', 'credential.setup'] as $purpose) {
            $identity = $purpose;
            $contracts->register(new MessageTemplateContract($identity, 1, $purpose, 'email', 'en',
                false, 'plain_text', [new MessageTemplateField('account.name', 'string', true)], 4096));
        }

        return $contracts;
    }
}
