<?php

declare(strict_types=1);

namespace App\Application\Installation;

use App\Application\Execution\DomainTransactionBoundary;
use App\Shared\Identity\CanonicalIdentifier;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Source-owned, non-serving staging boundary for one verified installation attempt.
 * It returns a bounded plan only; atomic installation remains a later package.
 */
final class ProtectedInstallationStaging
{
    public function __construct(
        private readonly DomainTransactionBoundary $transactions,
        private readonly ProtectedConsoleAuthority $console,
    ) {}

    public function prepare(InstallationInput $input, InstallationSecretVerification $verification): InstallationStagingPlan
    {
        if ($input->target->value !== $verification->target->value) {
            throw new InvalidArgumentException('Installation staging target mismatch.');
        }
        $this->console->assertAuthorized($input->target, ProtectedConsolePurpose::MainPortalInstallation);
        $fingerprint = hash('sha256', json_encode([
            'target' => $input->target->value,
            'ingress' => [$input->ingress->host, $input->ingress->kind, $input->ingress->generation],
            'operator_authorization' => $input->operatorAuthorization,
            'legal_name' => $input->legalName,
            'legal_form' => $input->legalForm,
            'professional_name' => $input->professionalName,
            'professional_association_reference' => $input->professionalAssociationReference,
            'owners' => array_map(static fn (CanonicalIdentifier $owner): string => $owner->value, $input->owners),
            'account_subject' => $input->accountSubject->value,
            'email' => $input->email,
            'credential_mode' => $input->credentialMode,
            'secret_id' => $verification->secretId,
            'generation' => $verification->generation,
        ], JSON_THROW_ON_ERROR));

        return $this->transactions->protectedInstallation(function () use ($input, $verification, $fingerprint): InstallationStagingPlan {
            /** @var object{state:string,generation:int|string}|null $control */
            $control = DB::table('installation_controls')->where('target_id', $input->target->value)
                ->sharedLock()->first(['state', 'generation']);
            /** @var object{id:string,state:string,generation:int|string,expires_at:string}|null $secret */
            $secret = DB::table('deployment_secrets')->where('id', $verification->secretId)
                ->where('target_id', $input->target->value)->sharedLock()
                ->first(['id', 'state', 'generation', 'expires_at']);
            if ($control === null || $control->state !== 'preparing'
                || (int) $control->generation !== $verification->generation
                || $secret === null || $secret->state !== 'issued'
                || (int) $secret->generation !== $verification->generation
                || CarbonImmutable::now()->gte(CarbonImmutable::parse($secret->expires_at))) {
                throw new InvalidArgumentException('Installation staging prerequisites are unavailable.');
            }

            return new InstallationStagingPlan(
                $input->target,
                $verification->secretId,
                $verification->generation,
                $input->ingress,
                $input->operatorAuthorization,
                $input->legalName,
                $input->legalForm,
                $input->professionalName,
                $input->professionalAssociationReference,
                $input->owners,
                $input->accountSubject,
                $input->email,
                $input->credentialMode,
                $fingerprint,
            );
        });
    }
}
