<?php

declare(strict_types=1);

namespace App\Application\Approval;

/** Protected, purpose-specific projections; frozen payload and reviewer source records never leak by default. */
final class ApprovalProjection
{
    /**
     * @param  object|array<string,mixed>  $request
     * @return array<string,mixed>
     */
    public function safeSummary(object|array $request, ApprovalProjectionAccess $access): array
    {
        /** @var array<string,mixed> $value */
        $value = is_array($request) ? $request : get_object_vars($request);
        if (! $access->mayViewSummary($value)) {
            throw new ApprovalSecureError;
        }

        return array_intersect_key($value, array_flip([
            'id', 'state', 'execution_control', 'current_stage', 'valid_from', 'valid_until', 'approved_at', 'completed_at',
        ]));
    }

    /**
     * @param  iterable<object|array<string,mixed>>  $events
     * @return list<array<string,mixed>>
     */
    public function safeHistory(iterable $events, ApprovalProjectionAccess $access): array
    {
        if (! $access->mayViewHistory([])) {
            throw new ApprovalSecureError;
        }
        $result = [];
        foreach ($events as $event) {
            /** @var array<string,mixed> $value */
            $value = is_array($event) ? $event : get_object_vars($event);
            if (! $access->mayViewHistory($value)) {
                throw new ApprovalSecureError;
            }
            $result[] = array_intersect_key($value, array_flip(['event', 'from_state', 'to_state', 'effective_at']));
        }

        return $result;
    }

    /**
     * @param  object|array<string,mixed>  $request
     * @return array<string,mixed>
     */
    public function reviewerView(object|array $request, ReviewerAuthorityBinding $binding, ApprovalResolutionContext $context, ApprovalProjectionAccess $access): array
    {
        $summary = $this->safeSummary($request, $access);
        /** @var array<string,mixed> $value */
        $value = is_array($request) ? $request : get_object_vars($request);
        $reviewer = $binding->safeReviewerView($context->actorReference, $context);

        return ['request' => $summary, 'reviewer' => $reviewer, 'stage' => $value['current_stage'] ?? null];
    }
}
