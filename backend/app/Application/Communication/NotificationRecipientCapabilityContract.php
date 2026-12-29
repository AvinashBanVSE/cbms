<?php

declare(strict_types=1);

namespace App\Application\Communication;

use InvalidArgumentException;

/** Provider-neutral, development-registered recipient selector capability metadata. */
final readonly class NotificationRecipientCapabilityContract
{
    private const SELECTOR_FAMILIES = [
        'specific_user', 'role', 'designated_administrator', 'actor_subject', 'record',
        'assignment', 'context', 'workflow', 'external',
    ];

    public function __construct(
        public string $code,
        public string $selectorFamily,
        public string $context,
        public string $purpose,
        public string $eligibility,
        public string $dataAccess,
        public string $eventTimeBasis = 'event',
    ) {
        foreach ([$code, $context, $purpose] as $value) {
            if (preg_match('/^[a-z][a-z0-9_.-]{0,99}$/D', $value) !== 1) {
                throw new InvalidArgumentException('Notification recipient capability contract is unavailable.');
            }
        }
        foreach ([$eligibility, $dataAccess] as $value) {
            if ($value === '' || trim($value) !== $value || mb_strlen($value) > 100
                || preg_match('/[\r\n\x00]/', $value) === 1) {
                throw new InvalidArgumentException('Notification recipient capability contract is unavailable.');
            }
        }
        if (! in_array($selectorFamily, self::SELECTOR_FAMILIES, true)
            || ! in_array($eventTimeBasis, ['event', 'current_authorized'], true)) {
            throw new InvalidArgumentException('Notification recipient capability contract is unavailable.');
        }
    }

    /** @return array{selector_family:string,context:string,purpose:string,eligibility:string,data_access:string,event_time_basis:string} */
    public function toArray(): array
    {
        return [
            'selector_family' => $this->selectorFamily,
            'context' => $this->context,
            'purpose' => $this->purpose,
            'eligibility' => $this->eligibility,
            'data_access' => $this->dataAccess,
            'event_time_basis' => $this->eventTimeBasis,
        ];
    }

    /** @param array<string,mixed> $value */
    public static function fromArray(string $code, array $value): self
    {
        if (! is_string($value['selector_family'] ?? null) || ! is_string($value['context'] ?? null)
            || ! is_string($value['purpose'] ?? null) || ! is_string($value['eligibility'] ?? null)
            || ! is_string($value['data_access'] ?? null) || ! is_string($value['event_time_basis'] ?? null)) {
            throw new InvalidArgumentException('Notification recipient capability contract is unavailable.');
        }

        return new self($code, $value['selector_family'], $value['context'], $value['purpose'],
            $value['eligibility'], $value['data_access'], $value['event_time_basis']);
    }
}
