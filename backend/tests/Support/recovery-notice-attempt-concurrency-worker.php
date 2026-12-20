<?php

declare(strict_types=1);

use App\Application\Communication\ProviderChannel;
use App\Application\Communication\ProviderRouteSelectionCandidate;
use App\Application\Communication\RecoveryNoticeAttemptLedger;
use App\Application\Communication\RecoveryNoticeIntentResolver;
use App\Application\Communication\RecoveryNoticePurposeContract;
use App\Shared\Identity\CanonicalIdentifier;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require dirname(__DIR__).'/bootstrap.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$label = getenv('CBMS_RECOVERY_NOTICE_LABEL') ?: '';
$intentId = getenv('CBMS_RECOVERY_NOTICE_INTENT') ?: '';
$accountId = getenv('CBMS_RECOVERY_NOTICE_ACCOUNT') ?: '';
$routeId = getenv('CBMS_RECOVERY_NOTICE_ROUTE') ?: '';
$contextKind = getenv('CBMS_RECOVERY_NOTICE_CONTEXT_KIND') ?: '';
$contextId = getenv('CBMS_RECOVERY_NOTICE_CONTEXT_ID') ?: '';
$connectionId = getenv('CBMS_RECOVERY_NOTICE_CONNECTION') ?: '';
$barrier = getenv('CBMS_RECOVERY_NOTICE_BARRIER') ?: '';
if (! in_array($label, ['first', 'second'], true) || $intentId === '' || $accountId === '' || $routeId === ''
    || $contextKind === '' || $contextId === '' || $connectionId === '' || $barrier === '') {
    fwrite(STDERR, "Invalid Recovery Notice concurrency worker configuration.\n");
    exit(2);
}

DB::statement("SET lock_timeout TO '10s'");
DB::select('SELECT set_config(?, ?, false)', ['application_name', 'recovery-notice-'.$label]);
file_put_contents($barrier.'/pid-'.$label, (string) DB::selectOne('SELECT pg_backend_pid() AS pid')->pid, LOCK_EX);
DB::beginTransaction();
try {
    $intent = (new RecoveryNoticeIntentResolver)->resolve(
        CanonicalIdentifier::fromString($intentId),
        CanonicalIdentifier::fromString($accountId),
    );
    $route = new ProviderRouteSelectionCandidate(
        CanonicalIdentifier::fromString($routeId),
        ProviderChannel::Email,
        RecoveryNoticePurposeContract::PURPOSE,
        $contextKind,
        CanonicalIdentifier::fromString($contextId),
        1,
        1,
        CanonicalIdentifier::fromString($connectionId),
        1,
        'fixture.route',
        1,
    );
    $attempt = app(RecoveryNoticeAttemptLedger::class)->prepare($intent, $route);
    file_put_contents($barrier.'/prepared-'.$label, $attempt->value, LOCK_EX);
    if (getenv('CBMS_RECOVERY_NOTICE_HOLD') === '1') {
        $deadline = microtime(true) + 15;
        while (! is_file($barrier.'/release-first')) {
            if (microtime(true) >= $deadline) {
                throw new RuntimeException('Recovery Notice concurrency release timed out.');
            }
            usleep(10_000);
        }
    }
    $sequence = DB::table('recovery_notice_delivery_attempts')->where('id', $attempt->value)->value('sequence');
    DB::commit();
    file_put_contents($barrier.'/result-'.$label, 'prepared:'.$sequence, LOCK_EX);
} catch (Throwable $exception) {
    while (DB::transactionLevel() > 0) {
        DB::rollBack();
    }
    file_put_contents($barrier.'/result-'.$label, $label === 'second' ? 'denied' : 'error', LOCK_EX);
    if ($label !== 'second') {
        fwrite(STDERR, 'First Recovery Notice worker failed: '.get_class($exception)."\n");
        exit(1);
    }
}
