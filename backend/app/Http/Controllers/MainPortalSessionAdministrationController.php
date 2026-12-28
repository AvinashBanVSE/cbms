<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Application\Execution\TrustedIngressProvider;
use App\Application\Security\MainPortalSessionAdministrationGatewayContract;
use App\Application\Security\SessionAdministrationOperation;
use App\Application\Security\SessionAdministrationProof;
use App\Application\Security\SessionAdministrationResult;
use App\Application\Security\SessionAdministrationTarget;
use App\Shared\Identity\CanonicalIdentifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

/** Protected HTTP adapter for the existing GF-04D administrative Session contract. */
final class MainPortalSessionAdministrationController extends Controller
{
    public function __construct(
        private readonly MainPortalSessionAdministrationGatewayContract $sessions,
        private readonly TrustedIngressProvider $ingress,
    ) {}

    public function revokeOther(Request $request, string $target): JsonResponse
    {
        return $this->revoke($request, $target, SessionAdministrationOperation::RevokeSelected, bulk: false);
    }

    public function bulkRevoke(Request $request, string $target): JsonResponse
    {
        return $this->revoke($request, $target, SessionAdministrationOperation::BulkRevoke, bulk: true);
    }

    public function viewOther(Request $request, string $target): JsonResponse
    {
        $data = $request->validate([
            'account' => ['required', 'string', 'regex:/^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D'],
            'session' => ['required', 'string', 'regex:/^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D'],
            'secret' => ['required', 'string', 'max:4096'],
            'target_account' => ['required', 'string', 'regex:/^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D'],
            'sessions' => ['required', 'array', 'min:1', 'max:16'],
            'sessions.*' => ['required', 'string', 'regex:/^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D'],
        ]);

        return response()->json(['sessions' => $this->sessions->view(
            CanonicalIdentifier::fromString($target),
            $this->ingress->resolve($request),
            CanonicalIdentifier::fromString($this->string($data, 'account')),
            CanonicalIdentifier::fromString($this->string($data, 'session')),
            $this->string($data, 'secret'),
            CanonicalIdentifier::fromString($this->string($data, 'target_account')),
            $this->identifiers($data, 'sessions'),
        )]);
    }

    public function history(Request $request, string $target): JsonResponse
    {
        $data = $request->validate([
            'account' => ['required', 'string', 'regex:/^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D'],
            'session' => ['required', 'string', 'regex:/^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D'],
            'secret' => ['required', 'string', 'max:4096'],
            'target_account' => ['required', 'string', 'regex:/^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D'],
            'history' => ['required', 'array', 'min:1', 'max:16'],
            'history.*' => ['required', 'string', 'regex:/^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D'],
        ]);

        return response()->json(['history' => $this->sessions->history(
            CanonicalIdentifier::fromString($target),
            $this->ingress->resolve($request),
            CanonicalIdentifier::fromString($this->string($data, 'account')),
            CanonicalIdentifier::fromString($this->string($data, 'session')),
            $this->string($data, 'secret'),
            CanonicalIdentifier::fromString($this->string($data, 'target_account')),
            $this->identifiers($data, 'history'),
        )]);
    }

    private function revoke(
        Request $request,
        string $target,
        SessionAdministrationOperation $operation,
        bool $bulk,
    ): JsonResponse {
        $rules = [
            'account' => ['required', 'string', 'regex:/^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D'],
            'session' => ['required', 'string', 'regex:/^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D'],
            'secret' => ['required', 'string', 'max:4096'],
            'password' => ['required', 'string', 'max:4096'],
            'mfa_code' => ['nullable', 'string', 'regex:/^[0-9]{6}$/D'],
            'target_account' => ['required', 'string', 'regex:/^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D'],
            'targets' => ['required', 'array', 'min:1', $bulk ? 'max:16' : 'max:1'],
            'targets.*.session' => ['required', 'string', 'regex:/^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D'],
            'targets.*.generation' => ['required', 'integer', 'min:1'],
            'reason' => ['required', 'string', 'max:150'],
            'request_key' => ['required', 'string', 'max:255'],
            'confirmation' => ['required', 'string', 'regex:/^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D'],
            'preview' => $bulk
                ? ['required', 'string', 'regex:/^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D']
                : ['prohibited'],
        ];
        $data = $request->validate($rules);

        $account = $this->string($data, 'account');
        $session = $this->string($data, 'session');
        $secret = $this->string($data, 'secret');
        $password = $this->string($data, 'password');
        $mfaCode = $this->nullableString($data, 'mfa_code');
        $targetAccount = $this->string($data, 'target_account');
        $reason = $this->string($data, 'reason');
        $requestKey = $this->string($data, 'request_key');
        $confirmation = $this->string($data, 'confirmation');
        $targets = $this->targets($data);
        $preview = $this->nullableString($data, 'preview');

        return response()->json($this->project($this->sessions->revoke(
            CanonicalIdentifier::fromString($target),
            $this->ingress->resolve($request),
            CanonicalIdentifier::fromString($account),
            CanonicalIdentifier::fromString($session),
            $secret,
            CanonicalIdentifier::fromString($targetAccount),
            $operation,
            $targets,
            $reason,
            $requestKey,
            CanonicalIdentifier::fromString($confirmation),
            new SessionAdministrationProof($password, $mfaCode),
            $preview === null ? null : CanonicalIdentifier::fromString($preview),
        )));
    }

    /**
     * @param  array<mixed>  $data
     * @return non-empty-list<SessionAdministrationTarget>
     */
    private function targets(array $data): array
    {
        $values = $data['targets'] ?? null;
        if (! is_array($values) || $values === []) {
            throw new InvalidArgumentException('The request is invalid.');
        }

        $targets = [];
        foreach ($values as $value) {
            if (! is_array($value) || array_diff(array_keys($value), ['session', 'generation']) !== []
                || count($value) !== 2 || ! is_string($value['session'] ?? null) || ! is_int($value['generation'] ?? null)) {
                throw new InvalidArgumentException('The request is invalid.');
            }
            $targets[] = new SessionAdministrationTarget(
                CanonicalIdentifier::fromString($value['session']),
                $value['generation'],
            );
        }

        return $targets;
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

        $first = array_shift($values);
        if (! is_string($first)) {
            throw new InvalidArgumentException('The request is invalid.');
        }

        $identifiers = [CanonicalIdentifier::fromString($first)];
        foreach ($values as $value) {
            if (! is_string($value)) {
                throw new InvalidArgumentException('The request is invalid.');
            }
            $identifiers[] = CanonicalIdentifier::fromString($value);
        }

        return $identifiers;
    }

    /** @return array{attempt:string,outcomes:list<array{session:string,outcome:string,expected_generation:int,actual_generation:int}>} */
    private function project(SessionAdministrationResult $result): array
    {
        return [
            'attempt' => $result->attempt->value,
            'outcomes' => array_map(static fn (array $outcome): array => [
                'session' => $outcome['session']->value,
                'outcome' => $outcome['outcome'],
                'expected_generation' => $outcome['expectedGeneration'],
                'actual_generation' => $outcome['actualGeneration'],
            ], $result->outcomes),
        ];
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
    private function nullableString(array $data, string $key): ?string
    {
        $value = $data[$key] ?? null;
        if ($value !== null && ! is_string($value)) {
            throw new InvalidArgumentException('The request is invalid.');
        }

        return $value;
    }
}
