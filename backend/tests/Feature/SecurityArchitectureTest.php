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
            'CentralAuthorization.php' => ['lockMany' => 5],
            '../Approval/ApprovalReviewerSelectors.php' => ['lockMany' => 1],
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

    public function test_application_writers_use_the_shared_fence_instead_of_lockout_as_a_lock_provider(): void
    {
        $root = dirname(__DIR__, 2).'/app/Application/';
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root));
        foreach ($files as $file) {
            if (! $file->isFile() || $file->getExtension() !== 'php') {
                continue;
            }
            $source = file_get_contents($file->getPathname());
            self::assertIsString($source);
            self::assertDoesNotMatchRegularExpression('/AdministrativeLockout::serializeChange\\s*\\(/', $source,
                $file->getPathname().' must use the shared security fence directly.');
        }
    }

    public function test_authorization_catalogue_uses_the_administrative_path_contract(): void
    {
        $root = dirname(__DIR__, 2).'/app/Application/Authorization/';
        $catalogue = file_get_contents($root.'AuthorizationCatalogue.php');
        $lockout = file_get_contents($root.'AdministrativeLockout.php');
        self::assertIsString($catalogue);
        self::assertIsString($lockout);
        self::assertDoesNotMatchRegularExpression('/\\bAdministrativeLockout\\b/', $catalogue);
        self::assertStringContainsString('AdministrativePathGuard', $catalogue);
        self::assertStringContainsString('implements AdministrativePathGuard, AuthorityChangeGuard', $lockout);
    }

    public function test_application_dependencies_follow_the_layer_allowlist_and_are_acyclic(): void
    {
        $edges = $this->applicationDependencyEdges();
        $allowed = [
            'Shared' => ['Shared'],
            'Domain' => ['Domain', 'Shared'],
            'Application' => ['Application', 'Domain', 'Shared'],
            'Infrastructure' => ['Infrastructure', 'Application', 'Domain', 'Shared'],
            'Http' => ['Http', 'Application', 'Domain', 'Shared'],
            'Console' => ['Console', 'Application', 'Domain', 'Shared'],
            'Providers' => ['Providers', 'Application', 'Domain', 'Shared', 'Infrastructure'],
        ];
        $violations = [];
        foreach ($edges as $from => $targets) {
            $sourceLayer = explode('\\', $from)[1] ?? '';
            foreach ($targets as $to) {
                $targetLayer = explode('\\', $to)[1] ?? '';
                if (! in_array($targetLayer, $allowed[$sourceLayer] ?? [], true)) {
                    $violations[] = $from.' -> '.$to;
                }
            }
        }

        self::assertSame([], $violations, 'Application source contains dependencies outside the explicit layer allowlist.');
        self::assertSame([], $this->dependencyCycles($edges), 'Application source contains a static dependency cycle.');
    }

    /** @return array<string,list<string>> */
    private function applicationDependencyEdges(): array
    {
        $root = dirname(__DIR__, 2).'/app/';
        $parser = (new ParserFactory)->createForNewestSupportedVersion();
        $finder = new NodeFinder;
        $classes = [];
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root));
        foreach ($files as $file) {
            if (! $file->isFile() || $file->getExtension() !== 'php') {
                continue;
            }
            $source = file_get_contents($file->getPathname());
            self::assertIsString($source);
            $nodes = $parser->parse($source);
            self::assertIsArray($nodes);
            foreach ($nodes as $namespaceNode) {
                if (! $namespaceNode instanceof Node\Stmt\Namespace_) {
                    continue;
                }
                $namespace = $namespaceNode->name?->toString() ?? '';
                $imports = [];
                foreach ($namespaceNode->stmts as $statement) {
                    if ($statement instanceof Node\Stmt\Use_) {
                        foreach ($statement->uses as $use) {
                            $imports[$use->alias?->toString() ?? $use->name->getLast()] = $use->name->toString();
                        }
                    } elseif ($statement instanceof Node\Stmt\GroupUse) {
                        foreach ($statement->uses as $use) {
                            $imports[$use->alias?->toString() ?? $use->name->getLast()] = $statement->prefix->toString().'\\'.$use->name->toString();
                        }
                    }
                }
                foreach ($finder->findInstanceOf($namespaceNode, Node\Stmt\ClassLike::class) as $class) {
                    if ($class->name === null) {
                        continue;
                    }
                    $identity = $namespace === '' ? $class->name->toString() : $namespace.'\\'.$class->name->toString();
                    $classes[$identity] = ['namespace' => $namespace, 'imports' => $imports, 'class' => $class];
                }
            }
        }

        $known = array_fill_keys(array_keys($classes), true);
        $edges = [];
        foreach ($classes as $identity => $info) {
            $edges[$identity] = [];
            foreach ($finder->findInstanceOf($info['class'], Node\Name::class) as $name) {
                $raw = $name->toString();
                if (in_array(strtolower($raw), ['self', 'static', 'parent'], true)) {
                    continue;
                }
                if (str_starts_with($raw, '\\') || str_starts_with($raw, 'App\\')) {
                    $target = ltrim($raw, '\\');
                } else {
                    [$head, $tail] = array_pad(explode('\\', $raw, 2), 2, '');
                    if (isset($info['imports'][$head])) {
                        $target = $info['imports'][$head].($tail === '' ? '' : '\\'.$tail);
                    } else {
                        $target = $info['namespace'].'\\'.$raw;
                    }
                }
                if ($target !== $identity && isset($known[$target])) {
                    $edges[$identity][$target] = true;
                }
            }
            $edges[$identity] = array_keys($edges[$identity]);
        }

        return $edges;
    }

    /** @param array<string,list<string>> $edges
     * @return list<string>
     */
    private function dependencyCycles(array $edges): array
    {
        $visiting = [];
        $visited = [];
        $path = [];
        $cycles = [];
        $visit = function (string $node) use (&$visit, &$visiting, &$visited, &$path, &$cycles, $edges): void {
            $visiting[$node] = true;
            $path[] = $node;
            foreach ($edges[$node] as $target) {
                if (isset($visiting[$target])) {
                    $start = array_search($target, $path, true);
                    $cycles[] = implode(' -> ', [...array_slice($path, $start === false ? 0 : $start), $target]);
                } elseif (! isset($visited[$target])) {
                    $visit($target);
                }
            }
            array_pop($path);
            unset($visiting[$node]);
            $visited[$node] = true;
        };
        foreach (array_keys($edges) as $node) {
            if (! isset($visited[$node])) {
                $visit($node);
            }
        }

        return array_values(array_unique($cycles));
    }
}
