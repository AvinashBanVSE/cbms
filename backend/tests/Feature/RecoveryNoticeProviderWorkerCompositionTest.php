<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Communication\RecoveryNoticeProviderAccess;
use App\Application\Communication\RecoveryNoticeProviderWorker;
use App\Application\Communication\FailClosedRecoveryNoticeProviderAccess;
use Tests\TestCase;

final class RecoveryNoticeProviderWorkerCompositionTest extends TestCase
{
    public function test_worker_is_composed_without_replacing_the_fail_closed_provider_boundary(): void
    {
        self::assertInstanceOf(RecoveryNoticeProviderWorker::class, app(RecoveryNoticeProviderWorker::class));
        self::assertInstanceOf(FailClosedRecoveryNoticeProviderAccess::class, app(RecoveryNoticeProviderAccess::class));
    }
}
