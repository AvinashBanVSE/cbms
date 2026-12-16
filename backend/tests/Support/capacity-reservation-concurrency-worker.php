<?php

declare(strict_types=1);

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
if ($pool === '' || $subject === '' || $attempt === '' || $barrier === '' || $label === '') {
    fwrite(STDERR, "Invalid capacity worker configuration.\n");
    exit(2);
}

try {
    DB::statement("SET lock_timeout TO '10s'");
    DB::statement("SET statement_timeout TO '30s'");
    DB::selectOne('SELECT set_config(?, ?, false)', ['application_name', 'cbms-capacity-'.$label]);
    DB::beginTransaction();
    file_put_contents($barrier.'/pid-'.$label, (string) DB::selectOne('SELECT pg_backend_pid() AS pid')->pid, LOCK_EX);
    $allocation = (new CapacityReservation)->reserve($pool, $subject, $attempt, 60);
    if (getenv('CBMS_CAPACITY_HOLD') === '1') {
        file_put_contents($barrier.'/reserved-ready', 'ready', LOCK_EX);
        $deadline = microtime(true) + 15;
        while (! is_file($barrier.'/release')) {
            if (microtime(true) >= $deadline) {
                throw new RuntimeException('Capacity reservation barrier timed out.');
            }
            usleep(10_000);
        }
    }
    DB::commit();
    fwrite(STDOUT, json_encode(['outcome' => 'reserved', 'allocation' => $allocation], JSON_THROW_ON_ERROR));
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
