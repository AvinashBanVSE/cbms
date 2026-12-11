<?php

declare(strict_types=1);

namespace App\Application\Authorization;

use App\Shared\Identity\CanonicalIdentifier;
use Illuminate\Support\Facades\DB;

/** The existing installation tuple is the sole protected authority reference. The GF-03C evaluator consumes it. */
final readonly class ProtectedRoleIdentity
{
    private function __construct(
        public CanonicalIdentifier $portal,
        public CanonicalIdentifier $account,
        public CanonicalIdentifier $role,
        public CanonicalIdentifier $assignment,
    ) {}

    public static function current(CanonicalIdentifier $portal, CanonicalIdentifier $account): ?self
    {
        /** @var object{role_id: string, assignment_id: string}|null $root */
        $root = DB::table('protected_root_identity as root')
            ->join('main_portal_identity as portal', 'portal.id', '=', 'root.portal_id')
            ->join('installation_controls as control', 'control.target_id', '=', 'portal.target_id')
            ->join('main_account_bindings as binding', 'binding.user_id', '=', 'root.account_id')
            ->where('root.portal_id', $portal->value)->where('root.account_id', $account->value)
            ->where('binding.portal_id', $portal->value)->where('control.state', 'installed')
            ->first(['root.role_id', 'root.assignment_id']);

        return $root === null ? null : new self($portal, $account,
            CanonicalIdentifier::fromString($root->role_id), CanonicalIdentifier::fromString($root->assignment_id));
    }
}
