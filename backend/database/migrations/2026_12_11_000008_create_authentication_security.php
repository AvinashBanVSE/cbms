<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('password_history', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('user_id');
            $table->string('hash', 255);
            $table->timestampTz('created_at', 6);
            $table->foreign('user_id')->references('user_id')->on('credential_identities')->restrictOnDelete();
            $table->index(['user_id', 'created_at']);
        });
        Schema::create('otp_channels', function (Blueprint $table): void {
            $table->uuid('user_id');
            $table->string('purpose', 80);
            $table->unsignedSmallInteger('resends')->default(0);
            $table->timestampTz('last_issued_at', 6)->nullable();
            $table->timestampTz('blocked_until', 6)->nullable();
            $table->primary(['user_id', 'purpose']);
            $table->foreign('user_id')->references('id')->on('user_masters')->restrictOnDelete();
        });
        Schema::create('otp_issues', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('user_id');
            $table->string('purpose', 80);
            $table->char('verifier', 64);
            $table->unsignedSmallInteger('wrong_attempts')->default(0);
            $table->timestampTz('expires_at', 6);
            $table->timestampTz('consumed_at', 6)->nullable();
            $table->timestampTz('created_at', 6);
            $table->foreign(['user_id', 'purpose'])->references(['user_id', 'purpose'])->on('otp_channels')->restrictOnDelete();
            $table->index(['user_id', 'purpose', 'created_at']);
        });
        Schema::create('restricted_security_flows', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('user_id');
            $table->string('purpose', 50);
            $table->string('context_kind', 12);
            $table->uuid('business_id');
            $table->char('secret_verifier', 64);
            $table->string('mode', 20)->nullable();
            $table->boolean('otp_verified')->default(false);
            $table->boolean('temporary_verified')->default(false);
            $table->char('temporary_verifier', 64)->nullable();
            $table->timestampTz('expires_at', 6);
            $table->timestampTz('ended_at', 6)->nullable();
            $table->timestampTz('created_at', 6);
            $table->foreign('user_id')->references('id')->on('user_masters')->restrictOnDelete();
            $table->index(['user_id', 'purpose']);
        });
        Schema::create('totp_authenticators', function (Blueprint $table): void {
            $table->uuid('user_id')->primary();
            $table->text('encrypted_secret');
            $table->bigInteger('last_step')->nullable();
            $table->unsignedSmallInteger('failed_attempts')->default(0);
            $table->timestampTz('window_started_at', 6)->nullable();
            $table->timestampTz('enrolled_at', 6);
            $table->foreign('user_id')->references('id')->on('user_masters')->restrictOnDelete();
        });
        Schema::create('normal_sessions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('identity_id');
            $table->string('client', 10);
            $table->string('instance_key', 150)->nullable();
            $table->string('host_key', 253)->nullable();
            $table->unsignedBigInteger('host_generation')->nullable();
            $table->char('secret_verifier', 64);
            $table->unsignedBigInteger('generation')->default(1);
            $table->string('state', 12)->default('Active');
            $table->timestampTz('authenticated_at', 6);
            $table->timestampTz('last_activity_at', 6);
            $table->timestampTz('idle_deadline', 6);
            $table->timestampTz('absolute_deadline', 6);
            $table->timestampTz('ended_at', 6)->nullable();
            $table->string('end_reason', 150)->nullable();
            $table->foreign('identity_id')->references('id')->on('account_session_identities')->restrictOnDelete();
            $table->index(['identity_id', 'state', 'client']);
        });
        DB::statement("ALTER TABLE normal_sessions ADD CONSTRAINT session_shape CHECK (client IN ('web','desktop','mobile') AND state IN ('Active','Logged Out','Revoked','Expired') AND generation > 0 AND ((state = 'Active' AND ended_at IS NULL AND end_reason IS NULL) OR (state <> 'Active' AND ended_at IS NOT NULL AND end_reason IS NOT NULL)) AND ((client = 'web' AND host_key IS NOT NULL AND host_generation IS NOT NULL) OR (client <> 'web' AND host_key IS NULL AND host_generation IS NULL AND instance_key IS NOT NULL)))");
        DB::unprepared(<<<'SQL'
CREATE FUNCTION cbms_session_terminal_guard() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF TG_OP = 'DELETE' OR NEW.id IS DISTINCT FROM OLD.id OR NEW.identity_id IS DISTINCT FROM OLD.identity_id OR
       NEW.client IS DISTINCT FROM OLD.client OR NEW.instance_key IS DISTINCT FROM OLD.instance_key OR
       NEW.host_key IS DISTINCT FROM OLD.host_key OR NEW.host_generation IS DISTINCT FROM OLD.host_generation OR
       NEW.authenticated_at IS DISTINCT FROM OLD.authenticated_at OR NEW.absolute_deadline IS DISTINCT FROM OLD.absolute_deadline OR
       OLD.state <> 'Active' OR (NEW.state = 'Active' AND NEW.ended_at IS NOT NULL) OR NEW.generation < OLD.generation THEN
        RAISE EXCEPTION 'Session identity or terminal outcome is immutable';
    END IF;
    RETURN NEW;
END $$;
CREATE TRIGGER session_terminal_guard BEFORE UPDATE OR DELETE ON normal_sessions FOR EACH ROW EXECUTE FUNCTION cbms_session_terminal_guard();
SQL);
        foreach (['password_history', 'otp_channels', 'otp_issues', 'restricted_security_flows', 'totp_authenticators', 'normal_sessions'] as $table) {
            DB::statement("ALTER TABLE {$table} ENABLE ROW LEVEL SECURITY");
        }
    }

    public function down(): void
    {
        throw new RuntimeException('Credential and session history must not be discarded.');
    }
};
