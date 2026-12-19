<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Authorization\AuthorityChangeGuard;
use App\Application\Communication\LogicalMessageTemplateState;
use App\Application\Communication\MessageTemplateCatalogueStore;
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
        $store = new MessageTemplateCatalogueStore($this);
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
        $store = new MessageTemplateCatalogueStore($this);
        $actor = CanonicalIdentifier::generate();
        $template = $store->register('security', 'login.notice', 'Login notice', 'A sign-in notification',
            ['purpose' => 'session.security'], $actor, 'register login notice');
        try {
            $store->transition($template, 1, LogicalMessageTemplateState::Active, $actor, 'activate without evidence');
            self::fail('Activation without applicability, validation and impact evidence was accepted.');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('Message template activation evidence is unavailable.', $exception->getMessage());
        }
        $evidence = CanonicalIdentifier::generate();
        self::assertSame(2, $store->transition($template, 1, LogicalMessageTemplateState::Active, $actor,
            'activate reviewed template', $evidence, CanonicalIdentifier::generate(), CanonicalIdentifier::generate()));
        self::assertSame(LogicalMessageTemplateState::Active->value,
            DB::table('communication_message_templates')->where('id', $template->value)->value('state'));
        self::assertSame(3, $store->transition($template, 2, LogicalMessageTemplateState::Inactive, $actor,
            'stop new selection', impactReviewReference: CanonicalIdentifier::generate()));
        self::assertSame(4, $store->transition($template, 3, LogicalMessageTemplateState::Archived, $actor,
            'archive after impact review', impactReviewReference: CanonicalIdentifier::generate()));
        self::assertSame(LogicalMessageTemplateState::Archived->value,
            DB::table('communication_message_templates')->where('id', $template->value)->value('state'));
        self::assertSame(4, DB::table('communication_message_template_history')->where('template_id', $template->value)->count());
        $this->expectException(InvalidArgumentException::class);
        $store->transition($template, 4, LogicalMessageTemplateState::Active, $actor, 'attempt resurrection',
            CanonicalIdentifier::generate(), CanonicalIdentifier::generate(), CanonicalIdentifier::generate());
    }

    public function test_authorization_denial_rolls_back_template_write_and_database_rejects_bypass(): void
    {
        $store = new MessageTemplateCatalogueStore($this);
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
        $store = new MessageTemplateCatalogueStore($this);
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
}
