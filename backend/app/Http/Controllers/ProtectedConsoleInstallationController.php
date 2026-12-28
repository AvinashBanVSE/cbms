<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Application\Execution\CanonicalIngress;
use App\Application\Execution\TrustedIngressProvider;
use App\Application\Installation\InstallationInput;
use App\Application\Installation\InstallationSecretVerification;
use App\Application\Installation\InstallationStagingPlan;
use App\Application\Installation\ProtectedInstallationAttemptContract;
use App\Application\Installation\ProtectedInstallationContext;
use App\Application\Installation\ProtectedInstallationFinalizationAdmissionContract;
use App\Application\Installation\ProtectedInstallationStagingContract;
use App\Shared\Identity\CanonicalIdentifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

/**
 * Protected-console adapter for the non-serving installation lifecycle.
 * Authority and sensitive operator context come from qualified edge attributes;
 * the adapter never creates an installed portal or enables serving.
 */
final class ProtectedConsoleInstallationController extends Controller
{
    public function __construct(
        private readonly ProtectedInstallationAttemptContract $attempts,
        private readonly ProtectedInstallationStagingContract $staging,
        private readonly ProtectedInstallationContext $context,
        private readonly TrustedIngressProvider $ingress,
        private readonly ProtectedInstallationFinalizationAdmissionContract $finalization,
    ) {}

    public function begin(Request $request, string $target): JsonResponse
    {
        $data = $request->validate([
            'request_key' => ['required', 'string', 'max:255'],
            'reason' => ['required', 'string', 'max:255'],
            'lifetime_minutes' => ['sometimes', 'integer', 'min:1', 'max:15'],
        ]);
        // INS.R005 requires the canonical trusted ingress to be re-established
        // before a live installation secret can be issued.
        $this->requirePlatformIngress($request);

        $issued = $this->attempts->begin(
            CanonicalIdentifier::fromString($target),
            $this->context->operatorReference(),
            $this->string($data, 'reason'),
            $this->string($data, 'request_key'),
            $this->context->verifierKey(),
            $this->integer($data, 'lifetime_minutes', 15),
        );

        return response()->json([
            'target' => $issued->target->value,
            'secret_id' => $issued->secretId,
            'generation' => $issued->generation,
            'secret' => $issued->secret,
            'expires_at' => $issued->expiresAt->toIso8601String(),
        ]);
    }

    public function verify(Request $request, string $target): JsonResponse
    {
        $data = $request->validate([
            'secret' => ['required', 'string', 'max:4096'],
            'reason' => ['sometimes', 'string', 'max:255'],
            'request_key' => ['sometimes', 'string', 'max:255'],
        ]);
        $this->requirePlatformIngress($request);
        $verification = $this->attempts->verify(
            CanonicalIdentifier::fromString($target),
            $this->context->operatorReference(),
            $this->string($data, 'secret'),
            $this->context->verifierKey(),
            $this->optionalString($data, 'reason'),
            $this->optionalString($data, 'request_key'),
        );

        return response()->json([
            'target' => $verification->target->value,
            'secret_id' => $verification->secretId,
            'generation' => $verification->generation,
            'operator_reference' => $verification->operatorReference,
        ]);
    }

    public function status(Request $request, string $target): JsonResponse
    {
        // Even a non-secret lifecycle projection is restricted to the
        // qualified installation-console edge; it must not become a public
        // target-state oracle.
        $this->requirePlatformIngress($request);
        $this->context->operatorReference();
        $status = $this->attempts->status(CanonicalIdentifier::fromString($target));

        return response()->json([
            'target' => $status->target->value,
            'state' => $status->state,
            'generation' => $status->generation,
            'secret_state' => $status->secretState,
            'expires_at' => $status->expiresAt?->toIso8601String(),
            'wrong_attempts' => $status->wrongAttempts,
            'blocked_until' => $status->blockedUntil?->toIso8601String(),
        ]);
    }

    public function abort(Request $request, string $target): JsonResponse
    {
        $data = $request->validate([
            'request_key' => ['required', 'string', 'max:255'],
            'reason' => ['required', 'string', 'max:255'],
        ]);
        $this->requirePlatformIngress($request);
        $this->attempts->abort(
            CanonicalIdentifier::fromString($target),
            $this->context->operatorReference(),
            $this->string($data, 'reason'),
            $this->string($data, 'request_key'),
        );

        return response()->json(['status' => 'aborted']);
    }

    public function reconcileExpired(Request $request, string $target): JsonResponse
    {
        $data = $request->validate([
            'request_key' => ['required', 'string', 'max:255'],
            'reason' => ['required', 'string', 'max:255'],
        ]);
        $this->requirePlatformIngress($request);
        $this->attempts->reconcileExpired(
            CanonicalIdentifier::fromString($target),
            $this->context->operatorReference(),
            $this->string($data, 'reason'),
            $this->string($data, 'request_key'),
        );

        return response()->json(['status' => 'reconciled']);
    }

    public function stage(Request $request, string $target): JsonResponse
    {
        [$plan] = $this->prepareStage($request, $target);

        return response()->json([
            'target' => $plan->target->value,
            'secret_id' => $plan->secretId,
            'generation' => $plan->generation,
            'input_fingerprint' => $plan->inputFingerprint,
            'serving' => false,
        ]);
    }

    /**
     * Reconciles the bounded plan in the same protected-console request.
     * It remains non-serving and does not finalize installation.
     */
    public function stageAndReconcile(Request $request, string $target): JsonResponse
    {
        [$plan, $verification] = $this->prepareStage($request, $target);
        $reconciliation = $this->staging->reconcile($plan, $verification);

        return response()->json([
            'target' => $reconciliation->target->value,
            'secret_id' => $reconciliation->secretId,
            'generation' => $reconciliation->generation,
            'input_fingerprint' => $reconciliation->inputFingerprint,
            'reconciled_at' => $reconciliation->reconciledAt->toIso8601String(),
            'serving' => false,
        ]);
    }

    /**
     * Performs the exact protected confirmation and admission boundary only.
     * The default readiness composition fails closed; this endpoint never
     * creates an installed portal, consumes a secret, or enables serving.
     */
    public function finalizeAdmission(Request $request, string $target): JsonResponse
    {
        $data = $request->validate([
            'request_key' => ['required', 'string', 'max:255'],
            'confirmation' => ['required', 'string', 'max:255'],
        ]);
        [$plan, $verification] = $this->prepareStage($request, $target);
        $reconciliation = $this->staging->reconcile($plan, $verification);
        $admission = $this->finalization->admit(
            $plan,
            $reconciliation,
            $this->string($data, 'confirmation'),
            $this->string($data, 'request_key'),
        );

        return response()->json([
            'target' => $admission->target->value,
            'secret_id' => $admission->secretId,
            'generation' => $admission->generation,
            'input_fingerprint' => $admission->inputFingerprint,
            'confirmation_fingerprint' => $admission->confirmationFingerprint,
            'admitted_at' => $admission->admittedAt->toIso8601String(),
            'serving' => false,
        ]);
    }

    /** @return array{0: InstallationStagingPlan, 1: InstallationSecretVerification} */
    private function prepareStage(Request $request, string $target): array
    {
        $data = $request->validate([
            'secret' => ['required', 'string', 'max:4096'],
            'reason' => ['sometimes', 'string', 'max:255'],
            'request_key' => ['sometimes', 'string', 'max:255'],
            'operator_authorization' => ['required', 'string', 'max:150'],
            'legal_name' => ['required', 'string', 'max:255'],
            'legal_form' => ['required', 'string', 'max:100'],
            'professional_name' => ['required', 'string', 'max:255'],
            'professional_association_reference' => ['required', 'string', 'max:150'],
            'owners' => ['required', 'array', 'min:1'],
            'owners.*' => ['required', 'string', 'regex:/^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D'],
            'account_subject' => ['required', 'string', 'regex:/^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D'],
            'email' => ['required', 'email', 'max:254'],
            'credential_mode' => ['required', 'string', 'in:temporary_password,delivered_otp,both_required'],
        ]);
        $input = new InstallationInput(
            CanonicalIdentifier::fromString($target),
            $this->requirePlatformIngress($request),
            $this->string($data, 'operator_authorization'),
            $this->string($data, 'legal_name'),
            $this->string($data, 'legal_form'),
            $this->string($data, 'professional_name'),
            $this->string($data, 'professional_association_reference'),
            $this->identifiers($data, 'owners'),
            CanonicalIdentifier::fromString($this->string($data, 'account_subject')),
            $this->string($data, 'email'),
            $this->string($data, 'credential_mode'),
        );
        $verification = $this->attempts->verify(
            $input->target,
            $this->context->operatorReference(),
            $this->string($data, 'secret'),
            $this->context->verifierKey(),
            $this->optionalString($data, 'reason'),
            $this->optionalString($data, 'request_key'),
        );
        $plan = $this->staging->prepare($input, $verification);

        return [$plan, $verification];
    }

    private function requirePlatformIngress(Request $request): CanonicalIngress
    {
        $ingress = $this->ingress->resolve($request);
        if ($ingress->kind !== 'platform') {
            throw new InvalidArgumentException('Protected installation ingress unavailable.');
        }

        return $ingress;
    }

    /** @param array<mixed> $data */
    private function string(array $data, string $key): string
    {
        $value = $data[$key] ?? null;
        if (! is_string($value)) {
            throw new InvalidArgumentException('The request is invalid.');
        }

        return $value;
    }

    /** @param array<mixed> $data */
    private function integer(array $data, string $key, int $default): int
    {
        $value = $data[$key] ?? $default;
        if (! is_int($value)) {
            throw new InvalidArgumentException('The request is invalid.');
        }

        return $value;
    }

    /** @param array<mixed> $data */
    private function optionalString(array $data, string $key): ?string
    {
        $value = $data[$key] ?? null;

        return $value === null ? null : $this->string($data, $key);
    }

    /**
     * @param  array<mixed>  $data
     * @return non-empty-list<CanonicalIdentifier>
     */
    private function identifiers(array $data, string $key): array
    {
        $values = $data[$key] ?? null;
        if (! is_array($values) || $values === []) {
            throw new InvalidArgumentException('The request is invalid.');
        }

        $first = $values[0] ?? null;
        if (! is_string($first)) {
            throw new InvalidArgumentException('The request is invalid.');
        }
        $identifiers = [CanonicalIdentifier::fromString($first)];
        foreach (array_slice($values, 1) as $value) {
            if (! is_string($value)) {
                throw new InvalidArgumentException('The request is invalid.');
            }

            $identifiers[] = CanonicalIdentifier::fromString($value);
        }

        return $identifiers;
    }
}
