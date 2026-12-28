<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Authorization\AuthorityChangeGuard;
use App\Application\Support\AuthorizedSupportEscalationOperations;
use App\Application\Support\SupportEscalationLedger;
use App\Application\Support\SupportEscalationState;
use App\Shared\Identity\CanonicalIdentifier;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\TestCase;

final class AuthorizedSupportEscalationOperationsTest extends TestCase
{
    use DatabaseTransactions;

    public function test_escalation_operations_use_central_authority(): void
    {
        $guard = new class implements AuthorityChangeGuard
        {
            /** @var list<string> */
            public array $operations = [];

            public function verify(string $operation, ?CanonicalIdentifier $actor, array $before,
                array $after, string $reason): void
            {
                $this->operations[] = $operation;
                if (($after['record_family'] ?? null) !== 'support'
                    || ($after['record_type'] ?? null) !== 'support_escalation'
                    || ($after['source_ticket_id'] ?? null) === null) {
                    throw new InvalidArgumentException('Support escalation binding unavailable.');
                }
            }
        };
        $operations = new AuthorizedSupportEscalationOperations(new SupportEscalationLedger(), $guard);
        $escalation = CanonicalIdentifier::generate();
        $ticket = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();

        DB::transaction(function () use ($operations, $escalation, $ticket, $actor): void {
            DB::table('support_tickets')->insert([
                'id' => $ticket->value, 'ticket_reference' => 'TKT-000065', 'ticket_type' => 'question',
                'subject' => 'Authorized escalation ticket', 'description' => 'Details.',
                'requester_reference' => 'requester-65', 'account_context_reference' => 'account-65',
                'scope_reference' => 'organization-65', 'affected_entity_reference' => 'unit-65',
                'original_provider_reference' => 'provider-65', 'current_provider_reference' => 'provider-65',
                'state' => 'submitted', 'revision' => 1, 'idempotency_key' => 'support-ticket-key-65',
                'actor_reference' => $actor->value, 'reason' => 'materialize authorized escalation ticket',
                'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('support_ticket_history')->insert([
                'id' => CanonicalIdentifier::generate()->value, 'ticket_id' => $ticket->value, 'revision' => 1,
                'from_state' => null, 'to_state' => 'submitted', 'actor_reference' => $actor->value,
                'reason' => 'materialize authorized escalation ticket', 'snapshot' => '{}', 'recorded_at' => now(),
            ]);
            $operations->create(
                $escalation, 'ESC-000003', $ticket, 'hierarchical', 'desk-65', 'desk-66',
                '{"minimum_context":"service-impact"}', 'support-escalation-key-65', $actor,
                'create authorized escalation',
            );
            $operations->transition($escalation, 1, SupportEscalationState::Accepted, $actor, 'accept authorized escalation');
        });

        self::assertSame(['support_escalations.create', 'support_escalations.transition'], $guard->operations);
    }
}
