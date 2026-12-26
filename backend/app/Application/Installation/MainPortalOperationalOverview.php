<?php

declare(strict_types=1);

namespace App\Application\Installation;

use App\Application\Configuration\ConfigurationInitialization;
use App\Shared\Identity\CanonicalIdentifier;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** Read-only protected GF-05C overview; it does not install, configure or expose a route. */
final readonly class MainPortalOperationalOverview
{
    public function __construct(
        private ConfigurationInitialization $configuration,
        private ProtectedConsoleAuthority $console,
    ) {}

    /**
     * @return array{target: string, portal: string, owner: string, installation: string, generation: int, settings: list<array<string, mixed>>, operations: list<array<string, mixed>>}
     */
    public function read(CanonicalIdentifier $target): array
    {
        $this->console->assertAuthorized($target, ProtectedConsolePurpose::MainPortalSetupOverview);

        return DB::transaction(function () use ($target): array {
            /** @var object{id: string, generation: int|string}|null $portal */
            $portal = DB::table('main_portal_identity as portal')
                ->join('installation_controls as control', 'control.target_id', '=', 'portal.target_id')
                ->where('portal.target_id', $target->value)->where('control.state', 'installed')
                ->sharedLock()->first(['portal.id', 'control.generation']);
            if ($portal === null || ! is_numeric($portal->generation)) {
                throw new InvalidArgumentException('Main Portal overview unavailable.');
            }

            $owner = DB::table('protected_root_identity as root')
                ->join('main_account_bindings as binding', function (JoinClause $join): void {
                    $join->on('binding.user_id', '=', 'root.account_id')->on('binding.portal_id', '=', 'root.portal_id');
                })->where('root.portal_id', $portal->id)->value('root.account_id');
            if (! is_string($owner)) {
                throw new InvalidArgumentException('Main Portal protected identity unavailable.');
            }

            return [
                'target' => $target->value,
                'portal' => $portal->id,
                'owner' => $owner,
                'installation' => 'installed',
                'generation' => (int) $portal->generation,
                'settings' => $this->configuration->settings(CanonicalIdentifier::fromString($portal->id)),
                'operations' => $this->configuration->operations('main'),
            ];
        }, 3);
    }
}
