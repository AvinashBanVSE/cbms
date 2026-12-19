<?php

declare(strict_types=1);

namespace App\Application\Communication;

use App\Shared\Identity\CanonicalIdentifier;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** Resolves only the exact persisted intent and verified Email destination; it never dispatches. */
final readonly class RecoveryNoticeIntentResolver
{
    public function resolve(CanonicalIdentifier $intentId, CanonicalIdentifier $expectedAccount): RecoveryNoticeIntent
    {
        $row = DB::table('required_recovery_communication_intents as i')
            ->join('durable_outbox as o', 'o.id', '=', 'i.outbox_event_id')
            ->join('execution_attempts as a', 'a.id', '=', 'o.attempt_id')
            ->join('mandatory_audit as u', 'u.attempt_id', '=', 'a.id')
            ->join('user_masters as m', 'm.id', '=', 'i.account_id')
            ->where('i.id', $intentId->value)
            ->where('i.account_id', $expectedAccount->value)
            ->where('i.message_purpose', RecoveryNoticePurposeContract::PURPOSE)
            ->where('o.owner', 'security')->where('o.event', 'security.recovery_completed')
            ->where('a.owner', 'security')->where('a.operation', 'security.recovery_completed')
            ->where('a.status', 'committed')->where('a.context_key', $expectedAccount->value)
            ->where('u.owner', 'security')->where('u.event', 'security.recovery_completed')
            ->where('u.context_key', $expectedAccount->value)
            ->where('m.email_verified', true)
            ->whereNotNull('m.email')->where('m.email', '<>', '')
            ->first(['i.id', 'i.account_id', 'i.recovery_flow_id', 'i.recovery_purpose', 'i.message_purpose',
                'i.outbox_event_id', 'o.payload', 'o.attempt_id', 'a.request_key', 'a.outcome_key', 'u.facts']);

        if ($row === null || ! is_string($row->id ?? null) || ! is_string($row->account_id ?? null)
            || ! is_string($row->recovery_flow_id ?? null) || ! is_string($row->recovery_purpose ?? null)
            || ! is_string($row->message_purpose ?? null) || ! is_string($row->payload ?? null)
            || ! is_string($row->facts ?? null) || ! is_string($row->request_key ?? null)
            || ! is_string($row->outcome_key ?? null) || ! is_string($row->attempt_id ?? null)) {
            throw new InvalidArgumentException('Recovery notice intent or verified destination is unavailable.');
        }
        $payload = json_decode($row->payload, true);
        $facts = json_decode($row->facts, true);
        if (! is_array($payload) || ! is_array($facts)
            || ($payload['account'] ?? null) !== $row->account_id
            || ($payload['flow'] ?? null) !== $row->recovery_flow_id
            || ($payload['purpose'] ?? null) !== $row->recovery_purpose
            || ($facts['account'] ?? null) !== $row->account_id
            || ($facts['flow'] ?? null) !== $row->recovery_flow_id
            || ($facts['purpose'] ?? null) !== $row->recovery_purpose
            || $row->request_key !== $row->recovery_flow_id || $row->outcome_key !== $row->recovery_flow_id
            || $row->message_purpose !== RecoveryNoticePurposeContract::PURPOSE) {
            throw new InvalidArgumentException('Recovery notice event binding is unavailable.');
        }

        $contracts = new MessageTemplateContractRegistry;
        RecoveryNoticePurposeContract::register($contracts);
        $message = (new MessageTemplateRenderer($contracts))->render(
            RecoveryNoticePurposeContract::IDENTITY,
            RecoveryNoticePurposeContract::VERSION,
            RecoveryNoticePurposeContract::CONTENT,
            [],
            [],
            MessageTemplateRenderMode::Live,
        );

        return new RecoveryNoticeIntent($row->id, $row->account_id, $row->id, $message);
    }
}
