<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Support\RestrictedSupportIntakeLifecycle;
use App\Application\Support\RestrictedSupportIntakeState;
use InvalidArgumentException;
use Tests\TestCase;

final class RestrictedSupportIntakeLifecycleTest extends TestCase
{
    public function test_restricted_intake_requires_review_and_verification_before_conversion(): void
    {
        $lifecycle = new RestrictedSupportIntakeLifecycle();

        self::assertSame(RestrictedSupportIntakeState::UnderReview,
            $lifecycle->transition(RestrictedSupportIntakeState::Received,
                RestrictedSupportIntakeState::UnderReview));
        self::assertSame(RestrictedSupportIntakeState::Verified,
            $lifecycle->transition(RestrictedSupportIntakeState::UnderReview,
                RestrictedSupportIntakeState::Verified));
        self::assertSame(RestrictedSupportIntakeState::Converted,
            $lifecycle->transition(RestrictedSupportIntakeState::Verified,
                RestrictedSupportIntakeState::Converted));
        self::assertSame(RestrictedSupportIntakeState::Expired,
            $lifecycle->transition(RestrictedSupportIntakeState::UnderReview,
                RestrictedSupportIntakeState::Expired));
    }

    public function test_restricted_intake_rejects_unverified_conversion_and_terminal_revival(): void
    {
        $lifecycle = new RestrictedSupportIntakeLifecycle();

        foreach ([
            [RestrictedSupportIntakeState::Received, RestrictedSupportIntakeState::Converted],
            [RestrictedSupportIntakeState::UnderReview, RestrictedSupportIntakeState::Converted],
            [RestrictedSupportIntakeState::Rejected, RestrictedSupportIntakeState::UnderReview],
            [RestrictedSupportIntakeState::Expired, RestrictedSupportIntakeState::Verified],
            [RestrictedSupportIntakeState::Converted, RestrictedSupportIntakeState::UnderReview],
        ] as [$current, $next]) {
            try {
                $lifecycle->transition($current, $next);
                self::fail('Invalid restricted intake transition was accepted.');
            } catch (InvalidArgumentException $exception) {
                self::assertSame('Restricted support intake transition is unavailable.', $exception->getMessage());
            }
        }
    }
}
