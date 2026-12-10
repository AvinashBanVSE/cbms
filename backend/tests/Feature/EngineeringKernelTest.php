<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Execution\EventRegistry;
use App\Application\Execution\InitializationInventory;
use App\Application\Execution\OperationRegistry;
use App\Application\Execution\RegisteredOperation;
use App\Application\Execution\TrustedContext;
use App\Http\SafeApiError;
use App\Shared\Configuration\EffectiveSetting;
use App\Shared\Configuration\SettingDefinition;
use App\Shared\Configuration\TypedConfiguration;
use App\Shared\Identity\CanonicalIdentifier;
use App\Shared\Time\CanonicalTime;
use DateTimeImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Tests\TestCase;

final class EngineeringKernelTest extends TestCase
{
    private function definition(): SettingDefinition
    {
        return new SettingDefinition('security.max_attempts', 'Security', 'Master §6A', 'int', 5,
            ['main', 'provider', 'organization', 'unit'], true, true, 2, 1, 10);
    }

    public function test_only_canonical_uuid_v7_is_accepted(): void
    {
        $id = CanonicalIdentifier::generate();
        $this->assertSame($id->value, CanonicalIdentifier::fromString($id->value)->value);

        foreach (['00000000-0000-4000-8000-000000000000', '01890F7E-0000-7000-8000-000000000000', 'abc'] as $invalid) {
            try {
                CanonicalIdentifier::fromString($invalid);
                $this->fail('Noncanonical ID was accepted.');
            } catch (InvalidArgumentException) {
                $this->assertTrue(true);
            }
        }
    }

    public function test_utc_round_trip_and_kolkata_display_do_not_change_instant(): void
    {
        $instant = CanonicalTime::parseUtc('2026-12-10T00:00:00.123456Z');
        $this->assertSame('2026-12-10T00:00:00.123456Z', CanonicalTime::utc($instant));
        $this->assertSame('2026-12-10 05:30', CanonicalTime::kolkata($instant)->format('Y-m-d H:i'));
        $this->assertSame('2026-12-09T18:30:00.000000Z', CanonicalTime::utc(new DateTimeImmutable('2026-12-10T00:00:00+05:30')));
        foreach (['2026-02-30T00:00:00Z', '2026-12-10T00:00:00+05:30', '2026-12-10'] as $invalid) {
            try {
                CanonicalTime::parseUtc($invalid);
                $this->fail('Noncanonical instant was accepted.');
            } catch (InvalidArgumentException) {
                $this->assertTrue(true);
            }
        }
    }

    public function test_typed_configuration_resolves_precedence_without_coercion(): void
    {
        $settings = new TypedConfiguration();
        $settings->register($this->definition());
        $default = $settings->resolve('security.max_attempts', 'main');
        $this->assertSame([5, 'default', 2], [$default->value, $default->source, $default->valueVersion]);
        $inherited = $settings->resolve('security.max_attempts', 'provider', new EffectiveSetting('security.max_attempts', 3, 'override', 2, 9));
        $this->assertSame([3, 'inherited', 9], [$inherited->value, $inherited->source, $inherited->valueVersion]);
        $overridden = $settings->resolve('security.max_attempts', 'organization', $inherited, ['value' => 1, 'version' => 10]);
        $this->assertSame([1, 'override', 10], [$overridden->value, $overridden->source, $overridden->valueVersion]);
        $this->assertSame(5, $settings->resolve('security.max_attempts', 'main')->value);
    }

    public function test_invalid_overrides_and_stale_inheritance_fail_closed(): void
    {
        $settings = new TypedConfiguration();
        $settings->register($this->definition());
        foreach ([['value' => '5', 'version' => 1], ['value' => 11, 'version' => 1], ['value' => 3, 'version' => 0]] as $invalid) {
            try {
                $settings->resolve('security.max_attempts', 'unit', local: $invalid);
                $this->fail('Invalid override was accepted.');
            } catch (InvalidArgumentException) {
                $this->assertTrue(true);
            }
        }
        $this->expectException(InvalidArgumentException::class);
        $settings->resolve('security.max_attempts', 'provider', new EffectiveSetting('security.max_attempts', 4, 'default', 1, 1));
    }

    public function test_registration_and_inventory_are_contextual_metadata_only(): void
    {
        $settings = new TypedConfiguration();
        $settings->register($this->definition());
        $operations = new OperationRegistry($settings);
        $operations->register(new RegisteredOperation('security.login', 'Security', 'Group 04', ['main', 'provider'], ['security.max_attempts']));
        $inventory = new InitializationInventory($settings, $operations);
        $this->assertSame(['security.max_attempts'], $inventory->requiredBefore('security.login', 'provider'));
        $this->assertSame('Master §6A', $inventory->settings('provider')[0]['source']);
        $this->assertSame('default', $inventory->settings('unit')[0]['effectiveSource']);

        try {
            $inventory->requiredBefore('security.login', 'organization');
            $this->fail('Operation leaked into another context.');
        } catch (InvalidArgumentException) {
            $this->assertTrue(true);
        }
        $this->expectException(InvalidArgumentException::class);
        $operations->register(new RegisteredOperation('security.login', 'Security', 'Group 04', ['main']));
    }

    public function test_unregistered_prerequisite_and_event_are_rejected(): void
    {
        $registry = new OperationRegistry(new TypedConfiguration());
        try {
            $registry->register(new RegisteredOperation('security.login', 'Security', 'Group 04', ['main'], ['missing.setting']));
            $this->fail('Unknown dependency was accepted.');
        } catch (InvalidArgumentException) {
            $this->assertTrue(true);
        }
        $events = new EventRegistry();
        $events->register('security.login_attempt', 'Security');
        $this->assertSame('Security', $events->owner('security.login_attempt'));
        $this->expectException(InvalidArgumentException::class);
        $events->owner('security.unknown');
    }

    public function test_verified_context_carries_independent_account_and_context_ids(): void
    {
        $actor = CanonicalIdentifier::generate();
        $account = CanonicalIdentifier::generate();
        $tenant = CanonicalIdentifier::generate();
        $context = TrustedContext::fromVerifiedFacts($actor, $account, 'organization', $tenant, 'operate');
        $this->assertSame($tenant, $context->context);
        $this->assertNotSame($actor, $context->account);
        $this->expectException(InvalidArgumentException::class);
        TrustedContext::fromVerifiedFacts($actor, $account, 'arbitrary', $tenant, 'operate');
    }

    public function test_safe_errors_conceal_existence_and_diagnostics(): void
    {
        $denied = SafeApiError::render(new AuthorizationException('private grant and tenant'));
        $missing = SafeApiError::render(new ModelNotFoundException('private record'));
        $this->assertSame($missing->getContent(), $denied->getContent());
        $this->assertSame(404, $denied->getStatusCode());
        $validation = SafeApiError::render(ValidationException::withMessages(['private_email' => 'not found']));
        $this->assertSame(422, $validation->getStatusCode());
        $this->assertStringNotContainsString('private', (string) $validation->getContent());
        $this->assertSame(500, SafeApiError::render(new \RuntimeException('database password'))->getStatusCode());
    }

    public function test_unknown_api_route_has_safe_json_even_without_accept_header(): void
    {
        $this->get('/api/v1/nonexistent')->assertStatus(404)->assertExactJson(['message' => 'The requested resource is unavailable.']);
    }
}
