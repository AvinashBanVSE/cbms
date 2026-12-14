<?php

declare(strict_types=1);

namespace Tests\Feature;

use PhpParser\Node;
use PhpParser\NodeFinder;
use PhpParser\ParserFactory;
use PHPUnit\Framework\TestCase;

final class SecurityArchitectureTest extends TestCase
{
    public function test_shared_security_fence_and_policy_reader_do_not_depend_on_authority_orchestration(): void
    {
        $root = dirname(__DIR__, 2).'/app/';
        $boundaries = [
            'Shared/Security/SecurityChangeFence.php' => ['App\\Application\\', 'App\\Domain\\'],
            'Application/Configuration/SessionSettings.php' => [
                'App\\Application\\Authorization\\AdministrativeLockout',
                'App\\Application\\Authorization\\CentralAuthorization',
                'App\\Application\\Security\\SessionLedger',
            ],
        ];
        $parser = (new ParserFactory)->createForNewestSupportedVersion();
        $finder = new NodeFinder;

        foreach ($boundaries as $path => $prohibited) {
            $source = file_get_contents($root.$path);
            self::assertIsString($source);
            $nodes = $parser->parse($source);
            self::assertIsArray($nodes);
            $names = $finder->findInstanceOf($nodes, Node\Name::class);
            foreach ($names as $name) {
                foreach ($prohibited as $prefix) {
                    self::assertFalse(str_starts_with($name->toString(), $prefix),
                        $path.' introduces a prohibited dependency on '.$name->toString());
                }
            }
        }
    }

    public function test_central_account_rows_are_locked_only_through_the_fenced_account_boundary(): void
    {
        foreach ([
            'CentralAuthorization.php' => ['lockMany' => 4],
            'InitialRoleSelection.php' => ['lockMany' => 1],
        ] as $file => $expected) {
            $source = file_get_contents(dirname(__DIR__, 2).'/app/Application/Authorization/'.$file);
            self::assertIsString($source);
            self::assertDoesNotMatchRegularExpression("/DB::table\\('user_masters'\\)[^;]*?->lockForUpdate\\(/s", $source);
            self::assertSame($expected['lockMany'], substr_count($source, 'SecurityAccounts::lockMany('));
        }
    }

    public function test_restricted_proofs_depend_on_the_totp_capability_not_its_implementation(): void
    {
        $root = dirname(__DIR__, 2).'/app/';
        $proofs = file_get_contents($root.'Application/Security/RestrictedProofs.php');
        $authenticator = file_get_contents($root.'Application/Security/TotpAuthenticator.php');
        self::assertIsString($proofs);
        self::assertIsString($authenticator);
        self::assertDoesNotMatchRegularExpression('/\\bTotpAuthenticator\\b/', $proofs);
        self::assertStringContainsString('TotpChallengeVerifier', $proofs);
        self::assertStringContainsString('implements TotpChallengeVerifier', $authenticator);
    }
}
