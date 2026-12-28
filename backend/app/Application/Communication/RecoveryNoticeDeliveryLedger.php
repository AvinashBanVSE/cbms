<?php

declare(strict_types=1);

namespace App\Application\Communication;

use App\Shared\Identity\CanonicalIdentifier;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** Persists only the logical Recovery Notice Delivery; it has no dispatch capability. */
final class RecoveryNoticeDeliveryLedger
{
    public function materializePending(CanonicalIdentifier $intent, CanonicalIdentifier $account): void
    {
        $this->requireTransaction();
        $messageId = CanonicalIdentifier::generate();
        $now = now();
        DB::table('communication_messages')->insert([
            'id' => $messageId->value,
            'intent_id' => $intent->value,
            'template_identity' => RecoveryNoticePurposeContract::IDENTITY,
            'template_version' => RecoveryNoticePurposeContract::VERSION,
            'channel' => RecoveryNoticePurposeContract::CHANNEL,
            'purpose' => RecoveryNoticePurposeContract::PURPOSE,
            'language' => RecoveryNoticePurposeContract::LANGUAGE,
            'content_format' => 'plain_text',
            'content_hash' => hash('sha256', RecoveryNoticePurposeContract::CONTENT),
            'created_at' => $now,
        ]);
        $deliveryId = CanonicalIdentifier::generate();
        DB::table('recovery_notice_deliveries')->insert([
            'id' => $deliveryId->value,
            'intent_id' => $intent->value,
            'message_id' => $messageId->value,
            'account_id' => $account->value,
            'purpose' => RecoveryNoticePurposeContract::PURPOSE,
            'channel' => RecoveryNoticePurposeContract::CHANNEL,
            'state' => RecoveryNoticeDeliveryState::Pending->value,
            'suppression_reason' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        DB::table('recovery_notice_delivery_history')->insert([
            'id' => CanonicalIdentifier::generate()->value,
            'delivery_id' => $deliveryId->value,
            'intent_id' => $intent->value,
            'account_id' => $account->value,
            'sequence' => 1,
            'from_state' => null,
            'to_state' => RecoveryNoticeDeliveryState::Pending->value,
            'reason' => 'intent_created',
            'recorded_at' => $now,
        ]);
    }

    public function suppressForNotDispatched(
        CanonicalIdentifier $intent,
        CanonicalIdentifier $account,
        string $reason,
    ): void {
        if (! in_array($reason, ['eligible_email_unavailable', 'qualified_route_unavailable'], true)) {
            throw new InvalidArgumentException('Recovery notice suppression reason is not registered.');
        }
        $this->requireTransaction();

        $delivery = DB::table('recovery_notice_deliveries')->where('intent_id', $intent->value)
            ->where('account_id', $account->value)->where('purpose', RecoveryNoticePurposeContract::PURPOSE)
            ->where('channel', RecoveryNoticePurposeContract::CHANNEL)
            ->where('state', RecoveryNoticeDeliveryState::Pending->value)->lockForUpdate()->first(['id', 'state']);
        if ($delivery === null) {
            throw new InvalidArgumentException('Pending Recovery Notice Delivery is unavailable.');
        }
        DB::table('recovery_notice_delivery_history')->insert([
            'id' => CanonicalIdentifier::generate()->value,
            'delivery_id' => $delivery->id,
            'intent_id' => $intent->value,
            'account_id' => $account->value,
            'sequence' => 2,
            'from_state' => RecoveryNoticeDeliveryState::Pending->value,
            'to_state' => RecoveryNoticeDeliveryState::Suppressed->value,
            'reason' => $reason,
            'recorded_at' => now(),
        ]);

        $changed = DB::table('recovery_notice_deliveries')->where('id', $delivery->id)
            ->where('state', RecoveryNoticeDeliveryState::Pending->value)->update([
                'state' => RecoveryNoticeDeliveryState::Suppressed->value,
                'suppression_reason' => $reason,
                'updated_at' => now(),
            ]);
        if ($changed !== 1) {
            throw new InvalidArgumentException('Pending Recovery Notice Delivery is unavailable.');
        }
    }

    private function requireTransaction(): void
    {
        if (DB::transactionLevel() < 1) {
            throw new InvalidArgumentException('Recovery Notice Delivery work requires its owning transaction.');
        }
    }
}
