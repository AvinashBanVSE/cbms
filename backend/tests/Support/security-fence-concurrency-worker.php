<?php

declare(strict_types=1);

use App\Application\Authorization\RoleOwner;
use App\Application\Configuration\SessionSettings;
use App\Application\Security\AdministrativeRecoveryPurpose;
use App\Application\Security\RecoveryCommand;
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
if (! in_array($action, ['account', 'policy', 'recovery'], true) || $barrier === '' || ($action !== 'policy' && $account === '')) {
    fwrite(STDERR, "Invalid worker configuration.\n");
    exit(2);
}

DB::statement("SET lock_timeout TO '10s'");
DB::statement("SET statement_timeout TO '30s'");
DB::selectOne('SELECT set_config(?, ?, false)', ['application_name', 'cbms-security-fence-'.$action]);
$recovery = null;
if ($action === 'recovery') {
    $subject = CanonicalIdentifier::fromString($account);
    $binding = SecurityAccounts::binding($account);
    $version = DB::table('user_masters')->where('id', $account)->value('version');
    $generation = DB::table('credential_identities')->where('user_id', $account)->value('generation');
    if (! is_int($version) || ! is_int($generation)) {
        throw new RuntimeException('Missing recovery fixture.');
    }
    $recovery = new RecoveryCommand($subject, new RoleOwner('organization', CanonicalIdentifier::fromString($binding['business'])),
        $version, $generation, AdministrativeRecoveryPurpose::Password, 'Concurrent generation check');
}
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
    if ($recovery !== null) {
        SecurityAccounts::lock($recovery->subject);
        // The exact previous generation may identify a replay, never a second issuance.
        $recovery->assertTarget(false);
        try {
            $recovery->assertTarget(true);
            throw new RuntimeException('Stale generation admitted.');
        } catch (InvalidArgumentException) {
            file_put_contents($barrier.'/stale', 'rejected', LOCK_EX);
        }
    } elseif ($action === 'account') {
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
