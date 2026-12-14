<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Security\PasswordPolicy;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class PasswordPolicyTest extends TestCase
{
    public function test_ordinary_and_protected_owner_floors_preserve_approved_defaults(): void
    {
        (new PasswordPolicy)->validate('12345678');
        (new PasswordPolicy(protectedOwner: true, minimum: 15))->validate('123456789012345');

        foreach (['ordinary-minimum', 'protected-minimum', 'maximum', 'history-low', 'history-high'] as $case) {
            try {
                match ($case) {
                    'ordinary-minimum' => new PasswordPolicy(minimum: 7),
                    'protected-minimum' => new PasswordPolicy(minimum: 14, protectedOwner: true),
                    'maximum' => new PasswordPolicy(minimum: 65, maximum: 64),
                    'history-low' => new PasswordPolicy(history: 4),
                    'history-high' => new PasswordPolicy(history: 11),
                };
                self::fail('Invalid policy was accepted: '.$case);
            } catch (InvalidArgumentException) {
                self::addToAssertionCount(1);
            }
        }
    }

    public function test_ascii_printable_length_and_configured_composition_are_enforced(): void
    {
        $policy = new PasswordPolicy(minimum: 8, maximum: 64, uppercase: true, lowercase: true, number: true, special: true);
        $policy->validate('A!bcdef1');
        $policy->validate(str_repeat('A!bcdef1', 8));
        foreach (['A!bcdef', 'A!bcdef1'.str_repeat('x', 57), 'A!bc def1', "A!bc\ndef1", 'A!bcéef1', 'a!bcdef1', 'Abcdefg1'] as $invalid) {
            try {
                $policy->validate($invalid);
                self::fail('Password outside the effective policy was accepted.');
            } catch (InvalidArgumentException) {
                self::addToAssertionCount(1);
            }
        }
    }
}
