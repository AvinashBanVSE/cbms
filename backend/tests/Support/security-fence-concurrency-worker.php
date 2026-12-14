<?php

declare(strict_types=1);

use App\Application\Configuration\SessionSettings;
use App\Application\Security\SecurityAccounts;
use App\Shared\Identity\CanonicalIdentifier;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require dirname(__DIR__).'/bootstrap.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$action = getenv('CBMS_SECURITY_FENCE_ACTION') ?: '';
$account = getenv('CBMS_SECURITY_FENCE_ACCOUNT') ?: '';
$barrier = getenv('CBMS_SECURITY_FENCE_BARRIER') ?: '';
if (! in_array($action, ['account', 'policy'], true) || $barrier === '' || ($action === 'account' && $account === '')) {
    fwrite(STDERR, "Invalid worker configuration.\n");
    exit(2);
}

DB::statement("SET lock_timeout TO '10s'");
DB::statement("SET statement_timeout TO '30s'");
DB::selectOne('SELECT set_config(?, ?, false)', ['application_name', 'cbms-security-fence-'.$action]);
file_put_contents($barrier.'/pid', (string) DB::selectOne('SELECT pg_backend_pid() AS pid')->pid, LOCK_EX);
file_put_contents($barrier.'/ready', 'ready', LOCK_EX);
$deadline = microtime(true) + 15;
while (! is_file($barrier.'/attempt')) {
    if (microtime(true) >= $deadline) {
        fwrite(STDERR, "Concurrency test attempt barrier timed out.\n");
        exit(1);
    }
    usleep(10_000);
}
DB::beginTransaction();
try {
    if ($action === 'account') {
        SecurityAccounts::lockMany(CanonicalIdentifier::fromString($account));
    } else {
        SessionSettings::serializePolicy();
    }
    file_put_contents($barrier.'/acquired', 'ready', LOCK_EX);
    $deadline = microtime(true) + 15;
    while (! is_file($barrier.'/release')) {
        if (microtime(true) >= $deadline) {
            throw new RuntimeException('Concurrency test barrier timed out.');
        }
        usleep(10_000);
    }
    DB::commit();
    file_put_contents($barrier.'/result', 'completed', LOCK_EX);
} catch (Throwable $error) {
    while (DB::transactionLevel() > 0) {
        DB::rollBack();
    }
    fwrite(STDERR, $error::class."\n");
    exit(1);
}
