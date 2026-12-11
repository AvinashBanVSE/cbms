<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE TABLE authorization_scope_mappings (
    id uuid PRIMARY KEY,
    account_id uuid NOT NULL REFERENCES user_masters(id),
    context_id uuid NOT NULL,
    target_id uuid NOT NULL,
    selector text NOT NULL CHECK (selector IN ('Self', 'Selected', 'Snapshot', 'Dynamic')),
    initial_assignment_id uuid REFERENCES authorization_role_assignments(id),
    created_at timestamptz NOT NULL,
    ended_at timestamptz CHECK (ended_at >= created_at),
    CHECK (selector <> 'Self' OR target_id = context_id),
    CHECK ((selector = 'Dynamic') = (initial_assignment_id IS NOT NULL)),
    CHECK (selector <> 'Dynamic' OR target_id = context_id)
);
CREATE UNIQUE INDEX authorization_scope_current
    ON authorization_scope_mappings (account_id, context_id, target_id, selector) WHERE ended_at IS NULL;
CREATE TABLE authorization_direct_grants (
    id uuid PRIMARY KEY,
    account_id uuid NOT NULL REFERENCES user_masters(id),
    context_id uuid NOT NULL,
    permission_id uuid NOT NULL REFERENCES authorization_permissions(id),
    capability text NOT NULL CHECK (capability IN ('use', 'manage')),
    created_at timestamptz NOT NULL,
    ended_at timestamptz CHECK (ended_at >= created_at)
);
CREATE UNIQUE INDEX authorization_direct_grant_current
    ON authorization_direct_grants (account_id, context_id, permission_id, capability) WHERE ended_at IS NULL;
ALTER TABLE authorization_scope_mappings ENABLE ROW LEVEL SECURITY;
ALTER TABLE authorization_direct_grants ENABLE ROW LEVEL SECURITY;
SQL);
    }

    public function down(): void
    {
        throw new LogicException('Authorization scope and grant history requires governed recovery.');
    }
};
