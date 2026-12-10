<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // Serialize competing link removals before either transaction can inspect the deferred minimum.
        DB::statement("CREATE FUNCTION cbms_ownership_link_lock() RETURNS trigger LANGUAGE plpgsql AS \$\$ BEGIN PERFORM 1 FROM ownership_sets WHERE id = OLD.set_id FOR UPDATE; RETURN OLD; END \$\$");
        DB::statement('CREATE TRIGGER ownership_link_serialization BEFORE DELETE ON ownership_links FOR EACH ROW EXECUTE FUNCTION cbms_ownership_link_lock()');

        DB::statement("CREATE FUNCTION cbms_portal_binding_guard() RETURNS trigger LANGUAGE plpgsql AS \$\$ BEGIN IF NEW.slot <> OLD.slot OR NEW.id <> OLD.id OR NEW.target_id <> OLD.target_id OR NEW.ownership_set_id <> OLD.ownership_set_id THEN RAISE EXCEPTION 'Portal identity binding is immutable'; END IF; RETURN NEW; END \$\$");
        DB::statement('CREATE TRIGGER portal_binding_immutable BEFORE UPDATE ON main_portal_identity FOR EACH ROW EXECUTE FUNCTION cbms_portal_binding_guard()');

        DB::statement("CREATE FUNCTION cbms_professional_binding_guard() RETURNS trigger LANGUAGE plpgsql AS \$\$ BEGIN IF TG_OP = 'DELETE' THEN IF EXISTS (SELECT 1 FROM installation_controls c JOIN main_portal_identity p ON p.target_id = c.target_id WHERE p.id = OLD.portal_id AND c.state = 'installed') THEN RAISE EXCEPTION 'Installed professional identity is required'; END IF; RETURN OLD; END IF; IF NEW.id <> OLD.id OR NEW.portal_id <> OLD.portal_id THEN RAISE EXCEPTION 'Professional identity binding is immutable'; END IF; RETURN NEW; END \$\$");
        DB::statement('CREATE TRIGGER professional_binding_immutable BEFORE UPDATE OR DELETE ON main_portal_professional_identity FOR EACH ROW EXECUTE FUNCTION cbms_professional_binding_guard()');
    }

    public function down(): void
    {
        DB::statement('DROP TRIGGER professional_binding_immutable ON main_portal_professional_identity');
        DB::statement('DROP FUNCTION cbms_professional_binding_guard()');
        DB::statement('DROP TRIGGER portal_binding_immutable ON main_portal_identity');
        DB::statement('DROP FUNCTION cbms_portal_binding_guard()');
        DB::statement('DROP TRIGGER ownership_link_serialization ON ownership_links');
        DB::statement('DROP FUNCTION cbms_ownership_link_lock()');
    }
};
