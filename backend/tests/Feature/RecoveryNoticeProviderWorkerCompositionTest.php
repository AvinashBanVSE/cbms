<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Communication\RecoveryNoticeProviderAccess;
use App\Application\Communication\RecoveryNoticeProviderWorker;
use App\Application\Communication\FailClosedRecoveryNoticeProviderAccess;
use App\Shared\Identity\CanonicalIdentifier;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class RecoveryNoticeProviderWorkerCompositionTest extends TestCase
{
    public function test_worker_is_composed_without_replacing_the_fail_closed_provider_boundary(): void
    {
        self::assertInstanceOf(RecoveryNoticeProviderWorker::class, app(RecoveryNoticeProviderWorker::class));
        self::assertInstanceOf(FailClosedRecoveryNoticeProviderAccess::class, app(RecoveryNoticeProviderAccess::class));
    }

    public function test_worker_rejects_provider_work_inside_an_owning_transaction(): void
    {
        $this->expectExceptionMessage('Provider work requires an independent commit.');

        DB::transaction(function (): void {
            app(RecoveryNoticeProviderWorker::class)->dispatch(
                CanonicalIdentifier::generate(),
                CanonicalIdentifier::generate(),
                CanonicalIdentifier::generate(),
            );
        });
    }
}
