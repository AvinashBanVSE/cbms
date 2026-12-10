<?php

declare(strict_types=1);

namespace App\Application\Execution;

use App\Shared\Identity\CanonicalIdentifier;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** Durable handoff only: the qualified adapter owns external delivery and receipt verification. */
final class OutboxDelivery
{
    public function __construct(private readonly EventRegistry $events) {}

    /** @return array{id: string, event: string, token: string, payload: string}|null */
    public function claim(string $owner, int $leaseSeconds): ?array
    {
        if ($owner === '' || $leaseSeconds < 1) {
            throw new InvalidArgumentException('Invalid outbox claim.');
        }

        return DB::transaction(function () use ($owner, $leaseSeconds): ?array {
            $row = DB::table('durable_outbox')->where('owner', $owner)->where('delivery_state', 'pending')
                ->orderBy('created_at')->lock('FOR UPDATE SKIP LOCKED')->first();
            if ($row === null) {
                return null;
            }
            if (! is_string($row->id) || ! is_string($row->event) || ! is_string($row->payload)
                || $this->events->owner($row->event) !== $owner) {
                throw new InvalidArgumentException('Unregistered outbox item.');
            }
            $token = CanonicalIdentifier::generate()->value;
            DB::table('durable_outbox')->where('id', $row->id)->update([
                'delivery_state' => 'claimed', 'claim_token' => $token,
                'claimed_until' => now()->addSeconds($leaseSeconds), 'attempts' => DB::raw('attempts + 1'),
            ]);

            return ['id' => $row->id, 'event' => $row->event, 'token' => $token, 'payload' => $row->payload];
        }, 3);
    }

    /** Expired leases become uncertain; a second worker cannot silently redeliver. */
    public function fenceExpired(string $id): void
    {
        DB::table('durable_outbox')->where('id', $id)->where('delivery_state', 'claimed')
            ->where('claimed_until', '<=', now())->update(['delivery_state' => 'uncertain']);
    }

    /** External acknowledgement must be tied to this exact current lease and verified receipt. */
    public function acknowledge(string $id, string $token, string $receipt): void
    {
        if ($receipt === '') {
            throw new InvalidArgumentException('Missing delivery receipt.');
        }
        $changed = DB::table('durable_outbox')->where('id', $id)->where('delivery_state', 'claimed')
            ->where('claim_token', $token)->where('claimed_until', '>', now())->update([
                'delivery_state' => 'delivered', 'delivered_at' => now(), 'receipt_hash' => hash('sha256', $receipt),
                'claim_token' => null, 'claimed_until' => null,
            ]);
        if ($changed !== 1) {
            throw new InvalidArgumentException('Stale delivery claim.');
        }
    }

    /** Only an owning adapter's verified non-delivery proof may return an uncertain item to pending. */
    public function proveNotDelivered(string $id, callable $verifyNonDelivery): void
    {
        DB::transaction(function () use ($id, $verifyNonDelivery): void {
            $row = DB::table('durable_outbox')->where('id', $id)->lockForUpdate()->first();
            if ($row === null || $row->delivery_state !== 'uncertain' || $verifyNonDelivery($id) !== true) {
                throw new InvalidArgumentException('Non-delivery is not proven.');
            }
            DB::table('durable_outbox')->where('id', $id)->update([
                'delivery_state' => 'pending', 'claim_token' => null, 'claimed_until' => null,
            ]);
        }, 3);
    }
}
