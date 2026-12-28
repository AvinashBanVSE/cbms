<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Application\Execution\TrustedIngressProvider;
use App\Application\Security\MainPortalSessionGatewayContract;
use App\Shared\Identity\CanonicalIdentifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

/** Protected GF-05C API adapter; domain and ingress safeguards remain in the gateway. */
final class MainPortalSessionController extends Controller
{
    public function __construct(
        private readonly MainPortalSessionGatewayContract $sessions,
        private readonly TrustedIngressProvider $ingress,
    ) {}

    public function login(Request $request, string $target): JsonResponse
    {
        $data = $request->validate([
            'account' => ['required', 'string', 'regex:/^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D'],
            'identity' => ['required', 'string', 'regex:/^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D'],
            'user_code' => ['required', 'string', 'max:32'],
            'identifier_kind' => ['required', 'string', 'in:email,username,mobile'],
            'identifier' => ['required', 'string', 'max:320'],
            'password' => ['required', 'string', 'max:4096'],
            'mfa_code' => ['nullable', 'string', 'max:64'],
            'request_restricted_admission' => ['sometimes', 'boolean'],
        ]);

        return response()->json($this->sessions->login(
            CanonicalIdentifier::fromString($target),
            $this->ingress->resolve($request),
            CanonicalIdentifier::fromString($this->string($data, 'account')),
            CanonicalIdentifier::fromString($this->string($data, 'identity')),
            $this->string($data, 'user_code'),
            $this->string($data, 'identifier_kind'),
            $this->string($data, 'identifier'),
            $this->string($data, 'password'),
            $this->nullableString($data, 'mfa_code'),
            $request->boolean('request_restricted_admission'),
        ));
    }

    public function logout(Request $request, string $target): JsonResponse
    {
        $data = $request->validate([
            'account' => ['required', 'string', 'regex:/^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D'],
            'session' => ['required', 'string', 'regex:/^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D'],
            'secret' => ['required', 'string', 'max:4096'],
        ]);

        $status = $this->sessions->logout(
            CanonicalIdentifier::fromString($target),
            $this->ingress->resolve($request),
            CanonicalIdentifier::fromString($this->string($data, 'account')),
            CanonicalIdentifier::fromString($this->string($data, 'session')),
            $this->string($data, 'secret'),
        );

        return response()->json(['status' => $status]);
    }

    public function restrictedAdmissionOptions(Request $request, string $target): JsonResponse
    {
        $data = $request->validate([
            'account' => ['required', 'string', 'regex:/^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D'],
            'flow' => ['required', 'string', 'regex:/^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D'],
            'secret' => ['required', 'string', 'max:4096'],
        ]);

        return response()->json(['sessions' => $this->sessions->restrictedAdmissionOptions(
            CanonicalIdentifier::fromString($target),
            $this->ingress->resolve($request),
            CanonicalIdentifier::fromString($this->string($data, 'account')),
            CanonicalIdentifier::fromString($this->string($data, 'flow')),
            $this->string($data, 'secret'),
        )]);
    }

    public function completeRestrictedAdmission(Request $request, string $target): JsonResponse
    {
        $data = $request->validate([
            'account' => ['required', 'string', 'regex:/^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D'],
            'flow' => ['required', 'string', 'regex:/^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D'],
            'secret' => ['required', 'string', 'max:4096'],
            'selected_session' => ['required', 'string', 'regex:/^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D'],
        ]);

        return response()->json($this->sessions->completeRestrictedAdmission(
            CanonicalIdentifier::fromString($target),
            $this->ingress->resolve($request),
            CanonicalIdentifier::fromString($this->string($data, 'account')),
            CanonicalIdentifier::fromString($this->string($data, 'flow')),
            $this->string($data, 'secret'),
            CanonicalIdentifier::fromString($this->string($data, 'selected_session')),
        ));
    }

    public function owner(Request $request, string $target): JsonResponse
    {
        $data = $request->validate([
            'account' => ['required', 'string', 'regex:/^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D'],
            'session' => ['required', 'string', 'regex:/^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D'],
            'secret' => ['required', 'string', 'max:4096'],
        ]);

        $this->sessions->assertOwnerSession(
            CanonicalIdentifier::fromString($target),
            $this->ingress->resolve($request),
            CanonicalIdentifier::fromString($this->string($data, 'account')),
            CanonicalIdentifier::fromString($this->string($data, 'session')),
            $this->string($data, 'secret'),
        );

        return response()->json(['status' => 'owner_verified']);
    }

    public function ownSessions(Request $request, string $target): JsonResponse
    {
        $data = $request->validate([
            'account' => ['required', 'string', 'regex:/^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D'],
            'session' => ['required', 'string', 'regex:/^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D'],
            'secret' => ['required', 'string', 'max:4096'],
        ]);

        return response()->json(['sessions' => $this->sessions->ownSessions(
            CanonicalIdentifier::fromString($target),
            $this->ingress->resolve($request),
            CanonicalIdentifier::fromString($this->string($data, 'account')),
            CanonicalIdentifier::fromString($this->string($data, 'session')),
            $this->string($data, 'secret'),
        )]);
    }

    public function securityActivity(Request $request, string $target): JsonResponse
    {
        $data = $request->validate([
            'account' => ['required', 'string', 'regex:/^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D'],
            'session' => ['required', 'string', 'regex:/^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D'],
            'secret' => ['required', 'string', 'max:4096'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        return response()->json(['activity' => $this->sessions->ownSecurityActivity(
            CanonicalIdentifier::fromString($target),
            $this->ingress->resolve($request),
            CanonicalIdentifier::fromString($this->string($data, 'account')),
            CanonicalIdentifier::fromString($this->string($data, 'session')),
            $this->string($data, 'secret'),
            isset($data['limit']) && is_int($data['limit']) ? $data['limit'] : 50,
        )]);
    }

    public function logoutAll(Request $request, string $target): JsonResponse
    {
        $data = $request->validate([
            'account' => ['required', 'string', 'regex:/^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D'],
            'session' => ['required', 'string', 'regex:/^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D'],
            'secret' => ['required', 'string', 'max:4096'],
            'password' => ['required', 'string', 'max:4096'],
            'mfa_code' => ['nullable', 'string', 'max:64'],
        ]);

        $this->sessions->logoutAll(
            CanonicalIdentifier::fromString($target),
            $this->ingress->resolve($request),
            CanonicalIdentifier::fromString($this->string($data, 'account')),
            CanonicalIdentifier::fromString($this->string($data, 'session')),
            $this->string($data, 'secret'),
            $this->string($data, 'password'),
            $this->nullableString($data, 'mfa_code'),
        );

        return response()->json(['status' => 'logged_out_all']);
    }

    public function logoutOthers(Request $request, string $target): JsonResponse
    {
        $data = $request->validate([
            'account' => ['required', 'string', 'regex:/^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D'],
            'session' => ['required', 'string', 'regex:/^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D'],
            'secret' => ['required', 'string', 'max:4096'],
            'password' => ['required', 'string', 'max:4096'],
            'mfa_code' => ['nullable', 'string', 'max:64'],
        ]);

        $this->sessions->logoutOthers(
            CanonicalIdentifier::fromString($target),
            $this->ingress->resolve($request),
            CanonicalIdentifier::fromString($this->string($data, 'account')),
            CanonicalIdentifier::fromString($this->string($data, 'session')),
            $this->string($data, 'secret'),
            $this->string($data, 'password'),
            $this->nullableString($data, 'mfa_code'),
        );

        return response()->json(['status' => 'logged_out_others']);
    }

    public function revokeOwn(Request $request, string $target): JsonResponse
    {
        $data = $request->validate([
            'account' => ['required', 'string', 'regex:/^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D'],
            'session' => ['required', 'string', 'regex:/^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D'],
            'secret' => ['required', 'string', 'max:4096'],
            'password' => ['required', 'string', 'max:4096'],
            'mfa_code' => ['nullable', 'string', 'max:64'],
            'sessions' => ['required', 'array', 'min:1'],
            'sessions.*' => ['required', 'string', 'regex:/^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D'],
        ]);

        $outcomes = $this->sessions->revokeOwn(
            CanonicalIdentifier::fromString($target),
            $this->ingress->resolve($request),
            CanonicalIdentifier::fromString($this->string($data, 'account')),
            CanonicalIdentifier::fromString($this->string($data, 'session')),
            $this->string($data, 'secret'),
            $this->string($data, 'password'),
            $this->nullableString($data, 'mfa_code'),
            $this->identifiers($data, 'sessions'),
        );

        return response()->json(['status' => 'revoked', 'outcomes' => $outcomes]);
    }

    public function reportSuspicious(Request $request, string $target): JsonResponse
    {
        $data = $request->validate([
            'account' => ['required', 'string', 'regex:/^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D'],
            'session' => ['required', 'string', 'regex:/^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D'],
            'suspicious_session' => ['required', 'string', 'regex:/^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D'],
            'secret' => ['required', 'string', 'max:4096'],
            'password' => ['required', 'string', 'max:4096'],
            'mfa_code' => ['nullable', 'string', 'max:64'],
            'confirm' => ['required', 'accepted'],
        ]);

        $revocation = $this->sessions->reportSuspicious(
            CanonicalIdentifier::fromString($target),
            $this->ingress->resolve($request),
            CanonicalIdentifier::fromString($this->string($data, 'account')),
            CanonicalIdentifier::fromString($this->string($data, 'session')),
            $this->string($data, 'secret'),
            $this->string($data, 'password'),
            $this->nullableString($data, 'mfa_code'),
            CanonicalIdentifier::fromString($this->string($data, 'suspicious_session')),
        );

        return response()->json(['status' => 'reported', 'revocation' => $revocation]);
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
}
