<?php

declare(strict_types=1);

use App\Application\Execution\CanonicalIngress;
use App\Application\Security\DeliveredOtp;
use App\Application\Security\RestrictedProofs;
use App\Application\Security\SecretVerifier;
use App\Application\Security\SessionBinding;
use App\Application\Security\SessionBindingProvider;
use App\Application\Security\SessionLedger;
use App\Application\Security\SessionPolicy;
use App\Application\Security\TotpAuthenticator;
use App\Shared\Identity\CanonicalIdentifier;
use Illuminate\Contracts\Console\Kernel;

require dirname(__DIR__).'/bootstrap.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$action = getenv('CBMS_SESSION_LEDGER_ACTION') ?: '';
$encoded = getenv('CBMS_SESSION_LEDGER_INPUT') ?: '';
if (! in_array($action, ['admit', 'refresh'], true) || $encoded === '') {
    fwrite(STDERR, "Invalid session worker configuration.\n");
    exit(2);
}
$input = json_decode(base64_decode($encoded, true) ?: '', true, 512, JSON_THROW_ON_ERROR);
if (! is_array($input) || ! is_string($input['account'] ?? null) || ! is_string($input['business'] ?? null)) {
    fwrite(STDERR, "Invalid session worker input.\n");
    exit(2);
}

try {
    $account = CanonicalIdentifier::fromString($input['account']);
    $business = $input['business'];
    $verifiers = new SecretVerifier;
    $proofs = new RestrictedProofs($verifiers, new DeliveredOtp($verifiers));
    $totp = new TotpAuthenticator($proofs, $verifiers);
    $bindings = new class($business) implements SessionBindingProvider
    {
        public function __construct(private readonly string $business) {}

        public function current(CanonicalIdentifier $account, string $kind, string $business): ?SessionBinding
        {
            if ($kind !== 'customer' || $business !== $this->business) {
                return null;
            }

            return new SessionBinding('web', null, null,
                CanonicalIngress::fromVerifiedMapping('org.example.test', 'org.example.test', 'organization', 1));
        }
    };
    $ledger = new SessionLedger($verifiers, $totp, $bindings, new SessionPolicy, restrictedProofs: $proofs);
    if ($action === 'admit') {
        foreach (['identity', 'user_code', 'email', 'password'] as $key) {
            if (! is_string($input[$key] ?? null)) {
                throw new InvalidArgumentException('Incomplete admission fixture.');
            }
        }
        $result = $ledger->admit($account, CanonicalIdentifier::fromString($input['identity']), $input['user_code'],
            'email', $input['email'], $input['password']);
    } else {
        if (! is_string($input['id'] ?? null) || ! is_string($input['secret'] ?? null)) {
            throw new InvalidArgumentException('Incomplete rotation fixture.');
        }
        $result = ['id' => $input['id'], 'secret' => $ledger->refresh($account,
            CanonicalIdentifier::fromString($input['id']), $input['secret'])];
    }
    fwrite(STDOUT, json_encode($result, JSON_THROW_ON_ERROR));
} catch (Throwable $error) {
    fwrite(STDERR, $error::class."\n");
    exit(1);
}
