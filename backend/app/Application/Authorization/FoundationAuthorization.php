<?php

declare(strict_types=1);

namespace App\Application\Authorization;

use App\Application\Configuration\SecurityPolicyOperation;
use App\Application\Configuration\SessionPolicyOperation;
use App\Application\Execution\OperationRegistry;
use App\Application\Execution\RegisteredOperation;
use App\Application\Security\SessionAdministrationOperation;
use App\Domain\AccountIdentity\AssociationAction;
use InvalidArgumentException;

/** Development metadata only. A catalogue entry never activates its owning writer. */
final class FoundationAuthorization
{
    public const PROTECTION_OPERATIONS = ['clearances.grant', 'clearances.modify', 'clearances.suspend',
        'clearances.restore', 'clearances.revoke', 'classifications.customize'];

    public const PROTECTION_REVIEW_OPERATIONS = [...self::PROTECTION_OPERATIONS, 'clearances.expand'];

    public const ROLE_OPERATIONS = ['roles.create', 'roles.revise', 'roles.deactivate', 'roles.reactivate', 'roles.archive',
        'assignments.grant', 'assignments.revoke', 'templates.create', 'templates.from_role', 'roles.create_with_template',
        'templates.revise', 'templates.archive', 'templates.prefer'];

    /** @var list<string> */
    private const MANAGEMENT = ['accounts.create', 'accounts.lifecycle', ...self::ROLE_OPERATIONS, 'scopes.assign',
        'configuration.update', 'approvals.configure'];

    public static function roleReviewPermission(string $operation): string
    {
        return str_replace('.', '.review_', $operation);
    }

    /** @return list<array{key: string, resource: string, action: string, category: string, types: list<string>}> */
    public static function register(OperationRegistry $operations): array
    {
        $all = ['main', 'provider', 'organization', 'distributor', 'shop'];
        $permissions = [];
        foreach (self::MANAGEMENT as $key) {
            $permissions[] = self::permission($operations, $key, 'Sensitive', $all, 'Group 06; Master §§9.5,15.13');
        }
        foreach ([
            'delegations.issue' => $all,
            'delegations.govern' => $all,
            'restrictions.denies_manage' => $all,
            'restrictions.dynamic_manage' => ['main', 'organization'],
            'restrictions.exceptions_manage' => $all,
            'permission_catalogue.freeze' => ['main'],
            'permission_catalogue.unfreeze' => ['main'],
            'permission_catalogue.set_assignability' => ['main'],
            'permission_catalogue.label' => ['main'],
            'sub_portals.provision' => ['main'],
            'sub_portals.review_provision' => ['main'],
            'organizations.provision' => ['main', 'provider'],
            'organizations.review_provision' => ['main', 'provider'],
            'distributors.provision' => ['main', 'organization'],
            'distributors.review_provision' => ['main', 'organization'],
            'shops.provision' => ['main', 'organization'],
            'shops.review_provision' => ['main', 'organization'],
            'provider_identity.update' => ['provider'],
            'organization_identity.update' => ['organization'],
            'provider_commercial.onboard' => ['provider'],
            'provider_support.administer' => ['provider'],
            'provider_communications.configure' => ['provider'],
        ] as $key => $types) {
            $permissions[] = self::permission($operations, $key, 'Sensitive', $types, 'Group 06; Master §§9.5,15.13–15.17');
        }
        foreach (self::ROLE_OPERATIONS as $operation) {
            $permissions[] = self::permission($operations, self::roleReviewPermission($operation), 'Sensitive',
                $all, 'Master §§11.10,11.14; Group 06 and Group 09');
        }
        foreach (AssociationAction::cases() as $action) {
            $permissions[] = self::permission($operations, 'associations.'.$action->value, 'Sensitive',
                ['main', 'organization', 'distributor', 'shop'], 'Master §15.3; Group 03 account binding operation acceptance');
        }
        $permissions[] = self::permission($operations, 'designations.replace', 'Sensitive', ['main', 'provider', 'organization'], 'Master §§15.12.1–15.12.2; Group 05 §2');
        $permissions[] = self::permission($operations, 'accounts.review_recovery', 'Sensitive', ['main', 'provider', 'organization'], 'Master §15.12.5; Group 09 §2');
        $permissions[] = self::permission($operations, 'accounts.recover', 'Sensitive', ['main', 'provider', 'organization'], 'Master §15.12.5; Group 05 §3');
        $permissions[] = self::permission($operations, 'unit_identity.view', 'Normal', ['distributor', 'shop'], 'Master §§15.13,15.17');
        foreach (['sessions.view_other', 'sessions.revoke_other', 'sessions.bulk_revoke',
            'security_history.view_other', 'security_history.export_other'] as $key) {
            $permissions[] = self::permission($operations, $key, 'Sensitive', $all, 'Group 04 §8.16');
        }
        foreach (SessionAdministrationOperation::cases() as $operation) {
            $permissions[] = self::permission($operations, $operation->reviewPermission(), 'Sensitive', $all,
                'Master §11.10; Group 09 §3; Group 06 §§1–2', 'Security');
        }
        foreach ([
            'message_templates.register' => 'Group 12 §§9.1,9.4, G12.V004–V008',
            'message_templates.edit_draft' => 'Group 12 §§9.1,9.4, G12.V004–V008',
            'message_templates.activate' => 'Group 12 §9.4, G12.V004–V008',
            'message_templates.deactivate' => 'Group 12 §9.4, G12.V004–V008',
            'message_templates.archive' => 'Group 12 §9.4, G12.V004–V008',
            'message_templates.view_history' => 'Group 12 §9.4, G12.V004–V008',
            'message_template_variants.create_draft' => 'Group 12 §§9.4,12.9, Variant Version lifecycle',
            'message_template_variants.edit_draft' => 'Group 12 §§9.4,12.9, Variant Version lifecycle',
            'message_template_variants.discard_draft' => 'Group 12 §§9.4,12.9, Variant Version lifecycle',
            'message_template_variants.publish' => 'Group 12 §§9.4,12.9, Variant Version lifecycle',
            'message_template_variants.select_effective' => 'Group 12 §§9.4,12.9, Variant Version lifecycle',
            'message_template_variants.view_history' => 'Group 12 §§9.4,12.9, Variant Version lifecycle',
            'channel_catalogue.metadata_edit' => 'G12.H002',
            'channel_contract_versions.create_edit' => 'G12.H003',
            'channel_contract_versions.validate' => 'G12.H004',
            'channel_contract_versions.publish' => 'G12.H005',
            'channel_contract_versions.discard' => 'G12.H006',
            'channel_contract_versions.select_effective' => 'G12.H007',
            'channel_catalogue.activate' => 'G12.H008',
            'channel_catalogue.deactivate' => 'G12.H009',
            'channel_catalogue.archive' => 'G12.H010',
            'channel_catalogue.view_history' => 'G12.H011',
        ] as $key => $requirement) {
            $source = str_starts_with($key, 'message_templates.') || str_starts_with($key, 'message_template_variants.')
                ? $requirement.'; Group 06 §§1–2'
                : 'Group 12 §16.6 '.$requirement.'; Group 06 §§1–2';
            $permissions[] = self::permission($operations, $key, 'Sensitive', ['main'], $source, 'Communication');
        }
        foreach ([
            'provider_configuration.configure_draft' => 'Group 12 §8.2 CPR.R002,R008–R012',
            'provider_configuration.qualify' => 'Group 12 §8.2 CPR.R014',
            'provider_configuration.activate' => 'Group 12 §8.2 CPR.R008,R010',
            'provider_configuration.deactivate' => 'Group 12 §8.2 CPR.R008,R011',
            'provider_configuration.archive' => 'Group 12 §8.2 CPR.R008,R012',
        ] as $key => $requirement) {
            $permissions[] = self::permission($operations, $key, 'Sensitive', $all,
                $requirement.'; Group 06 §§1–2', 'Communication');
        }
        foreach (self::PROTECTION_REVIEW_OPERATIONS as $operation) {
            $permissions[] = self::permission($operations, str_replace('.', '.review_', $operation), 'Sensitive',
                $operation === 'classifications.customize' ? ['organization'] : $all, 'Group 09 §2; Group 10 §§1,2,5,6', 'DataProtection');
        }
        foreach (['clearances.view', 'clearances.grant', 'clearances.modify', 'clearances.expand', 'clearances.suspend', 'clearances.restore',
            'clearances.revoke', 'clearances.review', 'classifications.view', 'classifications.review'] as $key) {
            $permissions[] = self::permission($operations, $key, 'Sensitive', $all,
                'Master §§11.17–11.20; Group 10 §§2,5,6', 'DataProtection');
        }
        $permissions[] = self::permission($operations, 'classifications.customize', 'Sensitive', ['organization'],
            'Master §11.17; Group 10 §§1,2', 'DataProtection');
        foreach (SessionPolicyOperation::cases() as $operation) {
            if ($operation !== SessionPolicyOperation::View) {
                $permissions[] = self::permission($operations, $operation->reviewPermission(), 'Sensitive',
                    $operation->permissionKinds(), 'Master §§11.6–11.15; Group 09 §2', 'security');
            }
            $permissions[] = self::permission($operations, $operation->value,
                $operation === SessionPolicyOperation::View ? 'Normal' : 'Sensitive',
                $operation->permissionKinds(), 'Group 04 SES.R010, SES.R018; Master §§10.8,15.14', 'security');
        }
        foreach (SecurityPolicyOperation::cases() as $operation) {
            if ($operation !== SecurityPolicyOperation::View) {
                $permissions[] = self::permission($operations, $operation->reviewPermission(), 'Sensitive',
                    $operation->permissionKinds(), 'Master §§11.6–11.15; Group 09 §2', 'security');
            }
            $permissions[] = self::permission($operations, $operation->value,
                $operation === SecurityPolicyOperation::View ? 'Normal' : 'Sensitive',
                $operation->permissionKinds(), 'Master §§10.5–10.8; Group 04 security policy', 'security');
        }

        foreach ([
            'own-account-security' => ['identifiers.request_verification', 'identifiers.complete_verification', 'identifiers.update_options', 'sessions.authenticate', 'sessions.view_own', 'sessions.logout_current',
                'sessions.revoke_own', 'sessions.logout_others', 'sessions.logout_all', 'sessions.report_suspicious'],
            'session-internal' => ['sessions.rotate', 'sessions.expire', 'sessions.invalidate', 'accounts.security_lock'],
            'restricted-session' => ['identifiers.verify_initial_email', 'sessions.restricted_admission', 'sessions.abandon_restricted', 'accounts.activate_after_setup'],
            'protected-owner-console' => ['sessions.protected_emergency_revoke'],
        ] as $authority => $keys) {
            foreach ($keys as $key) {
                $operations->register(new RegisteredOperation($key, 'Security', 'Group 04 §8.16',
                    $authority === 'protected-owner-console' ? ['main'] : ['main', 'provider', 'organization', 'unit'],
                    authoritySource: $authority));
            }
        }

        return $permissions;
    }

    /**
     * Development-selected, versioned Global Default profile. An entry is a candidate selection for the exact eligible owner.
     * Unit-local management depends on explicit parent authority at provisioning.
     *
     * @return array{name: string, version: int, scope: string, requires_parent_authority: bool, permissions: list<string>}
     */
    public static function profile(string $entity): array
    {
        [$name, $scope, $requiresParent, $permissions] = match ($entity) {
            'provider' => ['Service Provider Administrator', 'exact-provider-jurisdiction', false, [...self::MANAGEMENT,
                'provider_identity.update', 'organizations.provision', 'provider_commercial.onboard',
                'provider_support.administer', 'provider_communications.configure']],
            'organization' => ['Organization Administrator', 'organization-and-direct-children', false, [...self::MANAGEMENT,
                'organization_identity.update', 'distributors.provision', 'shops.provision']],
            'distributor' => ['Distributor Administrator', 'exact-distributor', true, ['unit_identity.view', 'accounts.create',
                'accounts.lifecycle', 'roles.create', 'roles.revise', 'assignments.grant', 'assignments.revoke', 'scopes.assign']],
            'shop' => ['Shop Administrator', 'exact-shop', true, ['unit_identity.view', 'accounts.create',
                'accounts.lifecycle', 'roles.create', 'roles.revise', 'assignments.grant', 'assignments.revoke', 'scopes.assign']],
            default => throw new InvalidArgumentException('No ordinary initial profile for this entity.'),
        };

        return ['name' => $name, 'version' => 1, 'scope' => $scope, 'requires_parent_authority' => $requiresParent, 'permissions' => $permissions];
    }

    /** @param list<string> $types
     * @return array{key: string, resource: string, action: string, category: string, types: list<string>}
     */
    private static function permission(OperationRegistry $operations, string $key, string $category, array $types, string $source, string $owner = 'Authorization'): array
    {
        [$resource, $action] = explode('.', $key, 2);
        $contexts = array_values(array_unique(array_map(
            static fn (string $type): string => in_array($type, ['distributor', 'shop'], true) ? 'unit' : $type,
            $types,
        )));
        $family = match ($resource) {
            'sessions', 'security_history' => 'session',
            default => null,
        };
        $operations->register(new RegisteredOperation($key, $owner, $source, $contexts, recordFamily: $family));

        return compact('key', 'resource', 'action', 'category', 'types');
    }
}
