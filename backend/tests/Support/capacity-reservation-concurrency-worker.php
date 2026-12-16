<?php

declare(strict_types=1);

use App\Application\Execution\AttemptReconciler;
use App\Application\Execution\CapacityReservation;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require dirname(__DIR__).'/bootstrap.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$pool = getenv('CBMS_CAPACITY_POOL') ?: '';
$subject = getenv('CBMS_CAPACITY_SUBJECT') ?: '';
$attempt = getenv('CBMS_CAPACITY_ATTEMPT') ?: '';
$barrier = getenv('CBMS_CAPACITY_BARRIER') ?: '';
$label = getenv('CBMS_CAPACITY_LABEL') ?: '';
$action = getenv('CBMS_CAPACITY_ACTION') ?: 'reserve';
$allocation = getenv('CBMS_CAPACITY_ALLOCATION') ?: '';
if ($pool === '' || $subject === '' || $attempt === '' || $barrier === '' || $label === ''
    || ! in_array($action, ['reserve', 'convert', 'release', 'commit'], true) || ($action === 'convert' && $allocation === '')) {
    fwrite(STDERR, "Invalid capacity worker configuration.\n");
    exit(2);
}

try {
    DB::statement("SET lock_timeout TO '10s'");
    DB::statement("SET statement_timeout TO '30s'");
    DB::selectOne('SELECT set_config(?, ?, false)', ['application_name', 'cbms-capacity-'.$label]);
    DB::beginTransaction();
    file_put_contents($barrier.'/pid-'.$label, (string) DB::selectOne('SELECT pg_backend_pid() AS pid')->pid, LOCK_EX);
    $capacity = new CapacityReservation;
    if ($action === 'reserve') {
        $allocation = $capacity->reserve($pool, $subject, $attempt, 60);
    } elseif ($action === 'convert') {
        $capacity->convert($pool, $allocation, $attempt);
    } elseif ($action === 'release') {
        (new AttemptReconciler)->proveNoncommit($attempt, static fn (): bool => false);
    } else {
        (new AttemptReconciler)->recordCommitted($attempt, 'Provisioning', 'provisioning.create', 'actor-1', 'tenant-'.$pool,
            'reconciled-'.$attempt);
    }
    if (getenv('CBMS_CAPACITY_HOLD') === '1') {
        file_put_contents($barrier.'/ready-'.$label, 'ready', LOCK_EX);
        $deadline = microtime(true) + 15;
        while (! is_file($barrier.'/release')) {
            if (microtime(true) >= $deadline) {
                throw new RuntimeException('Capacity reservation barrier timed out.');
            }
            usleep(10_000);
        }
    }
    DB::commit();
    $outcome = match ($action) {
        'reserve' => 'reserved',
        'convert' => 'converted',
        'release' => 'released',
        'commit' => 'committed',
    };
    fwrite(STDOUT, json_encode(['outcome' => $outcome, 'allocation' => $allocation], JSON_THROW_ON_ERROR));
} catch (InvalidArgumentException $error) {
    while (DB::transactionLevel() > 0) {
        DB::rollBack();
    }
    if ($error->getMessage() !== 'Capacity unavailable.') {
        fwrite(STDERR, $error::class.': '.$error->getMessage()."\n");
        exit(1);
    }
    fwrite(STDOUT, json_encode(['outcome' => 'denied'], JSON_THROW_ON_ERROR));
} catch (Throwable $error) {
    while (DB::transactionLevel() > 0) {
        DB::rollBack();
    }
    fwrite(STDERR, $error::class.': '.$error->getMessage()."\n");
    exit(1);
}
