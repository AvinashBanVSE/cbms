<?php

declare(strict_types=1);

namespace App\Application\Support;

use App\Shared\Database\DatabaseRow;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Reads bounded Support metrics from persisted ledgers without granting access or inventing service promises.
 *
 * @phpstan-type SlaMetric array{
 *     measured:int,
 *     met:int,
 *     breached:int,
 *     unknown:int,
 *     cancelled:int,
 *     compliance_percent:float|null,
 *     mean_elapsed_seconds:float|null
 * }
 */
final readonly class SupportMetricsReader
{
    /**
     * @return array{
     *     scope_reference:string,
     *     window:array{from:string,to:string,timezone:string},
     *     tickets:array{submitted:int,terminal:int,unknown_state:int,complaints:int},
     *     backlog:array{open_count:int,average_age_seconds:int|float,oldest_age_seconds:int,unknown_state_count:int},
     *     sla:array<string,SlaMetric>,
     *     first_response:SlaMetric,
     *     mean_resolution:array{measured:int,mean_elapsed_seconds:float|null},
     *     reopen_rate:array{numerator:int,denominator:int,percent:float|null},
     *     escalation_rate:array{numerator:int,denominator:int,percent:float|null},
     *     satisfaction:array{responses:int,average_rating:float|null}
     * }
     */
    public function snapshot(string $scopeReference, DateTimeInterface $from, DateTimeInterface $to): array
    {
        $this->requireReference($scopeReference);
        $fromAt = CarbonImmutable::instance($from)->utc();
        $toAt = CarbonImmutable::instance($to)->utc();
        if ($fromAt->greaterThanOrEqualTo($toAt)) {
            throw new InvalidArgumentException('Support metrics window is unavailable.');
        }

        $windowTickets = DB::table('support_tickets')
            ->where('scope_reference', $scopeReference)
            ->whereBetween('created_at', [$fromAt, $toAt])
            ->get(['id', 'state', 'ticket_type', 'created_at']);
        $allTickets = DB::table('support_tickets')
            ->where('scope_reference', $scopeReference)
            ->where('created_at', '<=', $toAt)
            ->get(['id', 'state', 'created_at']);

        $windowTicketIds = [];
        foreach ($windowTickets as $ticket) {
            $windowTicketIds[] = DatabaseRow::string($ticket, 'id');
        }
        $statesAtCutoff = $this->statesAt($allTickets, $toAt);
        $submitted = $windowTickets->count();
        $sla = $this->sla($scopeReference, $fromAt, $toAt);

        return [
            'scope_reference' => $scopeReference,
            'window' => [
                'from' => $fromAt->toIso8601String(),
                'to' => $toAt->toIso8601String(),
                'timezone' => 'UTC',
            ],
            'tickets' => [
                'submitted' => $submitted,
                'terminal' => $windowTickets->filter(fn (object $ticket): bool => in_array(
                    (string) $statesAtCutoff->get(DatabaseRow::string($ticket, 'id')),
                    ['resolved', 'closed', 'cancelled', 'rejected'], true,
                ))->count(),
                'unknown_state' => $windowTickets->filter(fn (object $ticket): bool => ! $statesAtCutoff->has(
                    DatabaseRow::string($ticket, 'id'),
                ))->count(),
                'complaints' => $windowTickets->where('ticket_type', 'complaint')->count(),
            ],
            'backlog' => $this->backlog($allTickets, $statesAtCutoff, $toAt),
            'sla' => $sla,
            'first_response' => $this->firstResponse($sla),
            'mean_resolution' => $this->meanResolution($scopeReference, $fromAt, $toAt),
            'reopen_rate' => $this->reopenRate($windowTicketIds, $fromAt, $toAt),
            'escalation_rate' => $this->escalationRate($windowTicketIds, $fromAt, $toAt, $submitted),
            'satisfaction' => $this->satisfaction($windowTicketIds, $fromAt, $toAt),
        ];
    }

    /** @param Collection<int,\stdClass> $tickets
     * @param  Collection<string,string>  $statesAtCutoff
     * @return array{open_count:int,average_age_seconds:int|float,oldest_age_seconds:int,unknown_state_count:int}
     */
    private function backlog(Collection $tickets, Collection $statesAtCutoff, CarbonImmutable $asOf): array
    {
        $unknownState = $tickets->filter(static fn (object $ticket): bool => ! $statesAtCutoff->has(
            DatabaseRow::string($ticket, 'id'),
        ))->count();
        $ages = $tickets->filter(static fn (object $ticket): bool => ! in_array(
            (string) $statesAtCutoff->get(DatabaseRow::string($ticket, 'id')),
            ['resolved', 'closed', 'cancelled', 'rejected'], true,
        ))->map(static function (object $ticket) use ($asOf): int {
            $createdAt = CarbonImmutable::parse(DatabaseRow::string($ticket, 'created_at'));

            return max(0, $asOf->getTimestamp() - $createdAt->getTimestamp());
        })->values()->all();
        $ages = array_map('intval', $ages);

        return [
            'open_count' => count($ages),
            'average_age_seconds' => $ages === [] ? 0 : round(array_sum($ages) / count($ages), 2),
            'oldest_age_seconds' => $ages === [] ? 0 : max($ages),
            'unknown_state_count' => $unknownState,
        ];
    }

    /** @param Collection<int,\stdClass> $tickets
     * @return Collection<string,string>
     */
    private function statesAt(Collection $tickets, CarbonImmutable $asOf): Collection
    {
        $ticketIds = [];
        foreach ($tickets as $ticket) {
            $ticketIds[] = DatabaseRow::string($ticket, 'id');
        }

        return DB::table('support_ticket_history')
            ->whereIn('ticket_id', $ticketIds)
            ->where('recorded_at', '<=', $asOf)
            ->orderBy('ticket_id')->orderByDesc('revision')
            ->get(['ticket_id', 'to_state'])
            ->groupBy('ticket_id')
            ->map(static function (Collection $history): string {
                $row = $history->first();
                if ($row === null) {
                    throw new InvalidArgumentException('Support ticket history state is unavailable.');
                }

                return DatabaseRow::string($row, 'to_state');
            });
    }

    /** @return array<string,SlaMetric> */
    private function sla(string $scopeReference, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $rows = DB::table('support_ticket_sla_measurements as measurement')
            ->join('support_tickets as ticket', 'ticket.id', '=', 'measurement.ticket_id')
            ->where('ticket.scope_reference', $scopeReference)
            ->whereBetween('measurement.event_at', [$from, $to])
            ->get(['measurement.cycle_type', 'measurement.outcome', 'measurement.elapsed_seconds']);
        $result = [];
        foreach (SupportSlaCycleType::cases() as $cycle) {
            $cycleRows = $rows->where('cycle_type', $cycle->value);
            $met = $cycleRows->where('outcome', SupportSlaMeasurementOutcome::Met->value)->count();
            $breached = $cycleRows->where('outcome', SupportSlaMeasurementOutcome::Breached->value)->count();
            $elapsed = $cycleRows->filter(static fn (object $row): bool => DatabaseRow::value($row, 'elapsed_seconds') !== null
                && in_array(DatabaseRow::string($row, 'outcome'), [SupportSlaMeasurementOutcome::Met->value,
                    SupportSlaMeasurementOutcome::Breached->value], true))
                ->map(static fn (object $row): int => DatabaseRow::integer($row, 'elapsed_seconds'))->values()->all();
            $measured = $met + $breached;
            $result[$cycle->value] = [
                'measured' => $measured,
                'met' => $met,
                'breached' => $breached,
                'unknown' => $cycleRows->where('outcome', SupportSlaMeasurementOutcome::Unknown->value)->count(),
                'cancelled' => $cycleRows->where('outcome', SupportSlaMeasurementOutcome::Cancelled->value)->count(),
                'compliance_percent' => $measured === 0 ? null : round($met / $measured * 100, 2),
                'mean_elapsed_seconds' => $elapsed === [] ? null : round(array_sum($elapsed) / count($elapsed), 2),
            ];
        }

        return $result;
    }

    /** @param array<string,SlaMetric> $sla
     * @return SlaMetric
     */
    private function firstResponse(array $sla): array
    {
        return $sla[SupportSlaCycleType::FirstMeaningfulResponse->value]
            ?? $this->emptySlaMetric();
    }

    /** @return array{measured:int,mean_elapsed_seconds:float|null} */
    private function meanResolution(string $scopeReference, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $elapsed = DB::table('support_ticket_sla_measurements as measurement')
            ->join('support_tickets as ticket', 'ticket.id', '=', 'measurement.ticket_id')
            ->where('ticket.scope_reference', $scopeReference)
            ->where('measurement.cycle_type', SupportSlaCycleType::Resolution->value)
            ->whereIn('measurement.outcome', [
                SupportSlaMeasurementOutcome::Met->value,
                SupportSlaMeasurementOutcome::Breached->value,
            ])
            ->whereBetween('measurement.event_at', [$from, $to])
            ->whereNotNull('measurement.elapsed_seconds')
            ->whereExists(function (Builder $query): void {
                $query->select(DB::raw('1'))
                    ->from('support_ticket_history as history')
                    ->whereColumn('history.ticket_id', 'measurement.ticket_id')
                    ->where('history.to_state', SupportTicketState::Resolved->value)
                    ->whereColumn('history.recorded_at', '<=', 'measurement.event_at');
            })
            ->pluck('measurement.elapsed_seconds')
            ->map(static fn (mixed $value): int => DatabaseRow::integerValue($value, 'elapsed_seconds'))
            ->all();

        return [
            'measured' => count($elapsed),
            'mean_elapsed_seconds' => $elapsed === [] ? null : round(array_sum($elapsed) / count($elapsed), 2),
        ];
    }

    /** @return SlaMetric */
    private function emptySlaMetric(): array
    {
        return [
            'measured' => 0, 'met' => 0, 'breached' => 0, 'unknown' => 0, 'cancelled' => 0,
            'compliance_percent' => null, 'mean_elapsed_seconds' => null,
        ];
    }

    /** @param list<string> $ticketIds
     * @return array{numerator:int,denominator:int,percent:float|null}
     */
    private function reopenRate(array $ticketIds, CarbonImmutable $from, CarbonImmutable $to): array
    {
        if ($ticketIds === []) {
            return ['numerator' => 0, 'denominator' => 0, 'percent' => null];
        }
        $history = DB::table('support_ticket_history')->whereIn('ticket_id', $ticketIds)
            ->whereBetween('recorded_at', [$from, $to])->get(['from_state', 'to_state']);
        $numerator = $history->where('from_state', SupportTicketState::Resolved->value)
            ->where('to_state', SupportTicketState::InProgress->value)->count();
        $denominator = $history->where('to_state', SupportTicketState::Resolved->value)->count();

        return ['numerator' => $numerator, 'denominator' => $denominator,
            'percent' => $denominator === 0 ? null : round($numerator / $denominator * 100, 2)];
    }

    /** @param list<string> $ticketIds
     * @return array{numerator:int,denominator:int,percent:float|null}
     */
    private function escalationRate(array $ticketIds, CarbonImmutable $from, CarbonImmutable $to, int $submitted): array
    {
        if ($ticketIds === [] || $submitted === 0) {
            return ['numerator' => 0, 'denominator' => $submitted, 'percent' => null];
        }
        $numerator = DB::table('support_escalations')->whereIn('source_ticket_id', $ticketIds)
            ->whereBetween('created_at', [$from, $to])->select('source_ticket_id')->distinct()
            ->count('source_ticket_id');

        return ['numerator' => $numerator, 'denominator' => $submitted,
            'percent' => round($numerator / $submitted * 100, 2)];
    }

    /** @param list<string> $ticketIds
     * @return array{responses:int,average_rating:float|null}
     */
    private function satisfaction(array $ticketIds, CarbonImmutable $from, CarbonImmutable $to): array
    {
        if ($ticketIds === []) {
            return ['responses' => 0, 'average_rating' => null];
        }
        $ratings = DB::table('support_ticket_feedback')->whereIn('ticket_id', $ticketIds)
            ->whereBetween('created_at', [$from, $to])->pluck('rating')
            ->map(static fn (mixed $rating): int => DatabaseRow::integerValue($rating, 'rating'))
            ->all();

        return ['responses' => count($ratings),
            'average_rating' => $ratings === [] ? null : round(array_sum($ratings) / count($ratings), 2)];
    }

    private function requireReference(string $value): void
    {
        if ($value === '' || trim($value) !== $value || mb_strlen($value) > 150
            || preg_match('/[\r\n\x00]/', $value)) {
            throw new InvalidArgumentException('Support metrics scope is unavailable.');
        }
    }
}
