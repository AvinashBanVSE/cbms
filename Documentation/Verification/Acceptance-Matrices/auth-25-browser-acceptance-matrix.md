# AUTH-25 Browser Acceptance Matrix

> **Historical checkpoint evidence — not greenfield acceptance.** The original evidence below is preserved. The Project Owner approved the replacement [Greenfield Roadmap](../../Development/Architecture/CBMS-Greenfield-Development-Roadmap.md) on 6 December 2026. Do not use these old implementation results, source paths, schema assumptions or scenario completion counts as current verification or as development dependencies. Preserve the underlying approved obligations and establish current traceability and evidence in the [single status register](../../Development/Backlog/authorization-development-backlog.md).

Status: foundation browser acceptance is repeatably verified (9/9) against a fresh isolated database. Populated acceptance ran 23/27 in the complete mutable-fixture suite; four late entity-picker lookups failed, while the ordinary-revocation failure passed in an isolated rerun. Populated suite repeatability remains incomplete and this matrix does not claim full AUTH-25 closure. The approved Master Decisions, D1–D4, authorization policy decisions, and stable backlog remain authoritative; this matrix does not create requirements.

Execution environment for the passing rows: Chromium through Playwright, Next.js at `127.0.0.1:3001`, Laravel at `127.0.0.1:19000`, disposable PostgreSQL database `cbms_group_eb_fresh`, fresh migrations, `PW_WORKERS=1`.

| Reference | Browser scenario | Test identifier | Context | Required security behavior | Persisted/runtime evidence | Result |
|---|---|---|---|---|---|---|
| AUTH-25 bootstrap/setup | Reject invalid deployment secret | `auth-25-foundation.spec.ts` — `rejects invalid deployment secret without changing installation state` | Main Portal installation | Invalid setup proof is rejected and cannot advance installation | Installation remains `setup_required` | PASS |
| AUTH-25 bootstrap/setup | Configure Main Portal | `auth-25-foundation.spec.ts` — `configures the Main Portal and persists owner-required stage` | Main Portal | Valid setup proof advances only the installation stage | API reports `owner_required`; Owner Setup renders | PASS |
| AUTH-25 bootstrap/setup | Reject setup replay and invalid owner password | `auth-25-foundation.spec.ts` — `rejects a second portal setup attempt and invalid owner password` | Main Portal | Setup replay returns conflict; browser validation prevents a short permanent password submission | Replay returns `409`; password control is invalid; stage remains `owner_required` | PASS |
| AUTH-25 bootstrap/setup | Create first Owner and prevent replay | `auth-25-foundation.spec.ts` — `creates the first owner, persists ready state, grants initial authority, and prevents replay` | Main Portal Owner | First owner creation transitions installation once and a second owner creation is rejected | Installation reports `ready`; generated user code is captured; replay returns `409` | PASS |
| AUTH-25 authentication | Reject invalid credentials and accept valid login identifier | `auth-25-foundation.spec.ts` — `rejects invalid credentials and accepts the persisted owner login` | Main Portal Owner | Wrong credentials fail; correct code + email creates a real authenticated session | Browser renders authenticated status; same-origin workspace API returns `200` and expected administration entries | PASS |
| AUTH-25 authentication/security | Login-identifier lifecycle and logout invalidation | `auth-25-foundation.spec.ts` — `manages login identifiers, enforces disabled aliases, and invalidates logout sessions` | Main Portal Owner | Identifier changes require the password; disabled email cannot authenticate; logout removes session authority; enabled username and mobile identifiers remain usable | Identifier API returns persisted flags; workspace returns `401` after logout; username and mobile login succeed; mobile identifier persists | PASS |
| AUTH-25 authorization boundary | Unauthenticated authorization protection | `auth-25-foundation.spec.ts` — `protects authorization API responses for unauthenticated browser sessions` | No authenticated entity context | Frontend presentation does not grant API access; direct API request is denied | Direct authorization catalogue request returns `401` | PASS |
| AUTH-25 MFA/OTP | Limited MFA challenge, enrollment, and OTP replay/expiry foundation | `auth-25-foundation.spec.ts` — `enforces real browser MFA challenge and one-time-code replay protection` | Main Portal Owner | Verifies only the observed authenticator enrollment/challenge and replay path; does not verify final Central OTP resend/attempt/blocking or all Group 04 client/context policies | Authenticator setup key confirmed; browser challenge succeeds; reused OTP returns `401` | PASS — limited prior scope, not complete Group 04 acceptance |
| AUTH-25 entity context | Portal/Sub-Portal/Organization/Distributor/Shop navigation and isolation | `auth-25-foundation.spec.ts` — `enforces populated hierarchy isolation, role administration, labels, and notification boundaries` | Populated disposable hierarchy | Exact association, scope, entity and manipulated-identifier requests fail closed | Real Sub-Portal, Organization, Distributor, and Shop records created; directory and context APIs expose persisted IDs; wrong-entity role lookup returns `404`; unrelated notification context returns `403`; lifecycle remains Draft | PASS |
| AUTH-25-A | Role modification, assignment, revocation, direct grants/removal, configured approval, grant ceilings, requester/reviewer rejection | No browser test | Populated Main Portal/Organization context | Independent requester/reviewer authority; exact role/entity binding; no unauthorized side effects; duplicate decision rejection | Backend `EntityRolesTest`, `PermissionCatalogueTest` support source behavior only; no browser evidence | UNVERIFIED — mandatory browser scenarios outstanding |
| AUTH-25-B | Direct Deny, expiry, exception creation/revocation and beneficiary isolation | No browser test | Populated entity and synthetic beneficiary | Deny enforcement, exact beneficiary binding, approval and expiry semantics | Backend `EntityRolesTest`, `DelegationDenyTest` support source behavior only; no browser evidence | UNVERIFIED — mandatory browser scenarios outstanding |
| AUTH-25-C | Scope assignment/modification/exclusion and clearance request/revocation/approval | No browser test | Populated entity with live association | Current association/scope and clearance authority; no cross-entity mutation | Backend scope/clearance tests support source behavior only; no browser evidence | UNVERIFIED — mandatory browser scenarios outstanding |
| AUTH-25-D | Stale approvals and execution-time requester/reviewer/policy/scope revalidation | No browser test | Populated approval workflows | Stale request invalidation, authority revalidation and duplicate execution prevention | Backend approval regression tests support source behavior only; no browser evidence | UNVERIFIED — mandatory browser scenarios outstanding |
| AUTH-25-E | Account provisioning, approvals, controlled credential/OTP delivery and exact entity binding | No browser test | Synthetic Organization/Sub-Portal users and approved test transport | Provisioning authorization, recipient isolation, credential delivery and no unauthorized account creation | Backend provisioning tests support source behavior only; no browser evidence | UNVERIFIED — mandatory browser scenarios outstanding |
| AUTH-25-F | Suspension, restoration, administrative recovery, lockout protection and session/token invalidation | No browser test | Synthetic account with populated authority | Lifecycle authority, recovery restrictions, last-administrator protection and invalidated sessions | Backend lifecycle/recovery tests support source behavior only; no browser evidence | UNVERIFIED — mandatory browser scenarios outstanding; resolved Group 05 owner-governance implementation cases remain separately pending |
| AUTH-25-G | Provider lifecycle, provider migration, customer/provider context and invalid migration rejection | No browser test | Populated provider/customer hierarchy | Provider authority, migration binding, session invalidation and no cross-provider mutation | Backend provider/migration tests support source behavior only; no browser evidence | UNVERIFIED — mandatory browser scenarios outstanding |
| AUTH-25-H | Distributor–Shop mapping initiation, Recipient Acceptance, rejection, withdrawal, deactivation/reactivation, termination, history and sibling isolation | No browser test | Populated Distributor–Shop records | Exact participant/record binding, approved seven-state lifecycle, seven-day validity policy, and deny-by-default mapping operations | Backend `BusinessMappingTest` supports source behavior only; no browser evidence | UNVERIFIED — mandatory browser scenarios outstanding |
| AUTH-25-I | Notification configuration, approved producer delivery, history, recipient isolation and deduplication | No browser test | Populated Business Entity and synthetic email transport | Approved channel only, effective recipient authorization, safe content, replay protection | Backend `BusinessNotificationTest` supports source behavior only; no browser evidence | UNVERIFIED — mandatory browser scenarios outstanding |
| AUTH-25 existing coverage | Roles/catalogue boundary, entity context, notification boundary, lifecycle read, authentication/MFA/setup | `frontend/e2e/auth-25-foundation.spec.ts` — nine existing named scenarios | Fresh disposable PostgreSQL and populated hierarchy | Real browser/API behavior and persisted setup/context evidence | Final prior run: **9 passed**; this does not satisfy AUTH-25-A through AUTH-25-I | PASS — limited existing coverage only |

## Group 10 — Sensitive Data and Clearance Acceptance

These 50 rows record the approved minimum Group 10 acceptance obligations. They are not new requirements and have not been runtime-executed in this documentary assignment.

| # | Scenario | Expected security outcome | Status |
|---:|---|---|---|
| 1 | Normal Permission / Sensitive Field | Sensitive fields are omitted unless classification, Read Permission, Scope, Context and Clearance permit them. | UNVERIFIED — future Development Acceptance |
| 2 | Sensitive Permission / field classification | Sensitive Permission does not classify every associated field Sensitive. | UNVERIFIED — future Development Acceptance |
| 3 | Customer strengthening | Authorized Customer configuration may strengthen eligible Normal data to Sensitive. | UNVERIFIED — future Development Acceptance |
| 4 | Baseline reduction | Customer configuration cannot reduce a Development Baseline. | UNVERIFIED — future Development Acceptance |
| 5 | Independent overlays | Removing one Customer overlay preserves other applicable protections. | UNVERIFIED — future Development Acceptance |
| 6 | Customer isolation | Configuration does not propagate between Organizations. | UNVERIFIED — future Development Acceptance |
| 7 | Provider relationship authority | Service Provider Relationship alone does not confer automatic Customer Classification Management Authority. Separately approved governing jurisdiction and explicit current authority remain applicable. | UNVERIFIED — future Development Acceptance |
| 8 | Unknown fields | Unknown or unclassified fields are not disclosed. | UNVERIFIED — future Development Acceptance |
| 9 | Security material | Sensitive Clearance cannot disclose non-disclosable security material. | UNVERIFIED — future Development Acceptance |
| 10 | Clearance without Permission | Clearance cannot substitute for Operation Permission. | UNVERIFIED — future Development Acceptance |
| 11 | Clearance without Scope | Clearance cannot substitute for target Scope. | UNVERIFIED — future Development Acceptance |
| 12 | User/Role union | Valid applicable User and Role Sensitive Grants compose positively. | UNVERIFIED — future Development Acceptance |
| 13 | Independent revocation | Revoking one Grant does not remove unrelated valid Grants. | UNVERIFIED — future Development Acceptance |
| 14 | Partial dimensions | Partial Grants cannot manufacture authority by combination. | UNVERIFIED — future Development Acceptance |
| 15 | Management/data separation | Clearance Management Authority does not grant Sensitive Data access. | UNVERIFIED — future Development Acceptance |
| 16 | Grant Ceiling | Management beyond the applicable Grant Ceiling is denied. | UNVERIFIED — future Development Acceptance |
| 17 | Self-amplification | Direct and indirect self-amplification is prevented. | UNVERIFIED — future Development Acceptance |
| 18 | Role Assignment expansion | Role Assignment validates actual Clearance Expansion. | UNVERIFIED — future Development Acceptance |
| 19 | Delegated management | Delegation cannot bypass Clearance Management Ceilings. | UNVERIFIED — future Development Acceptance |
| 20 | Issuer loss | Completed Entity-governed Grants survive issuer authority loss. | UNVERIFIED — future Development Acceptance |
| 21 | Expiry | Grant becomes ineffective at End Time without a background worker. | UNVERIFIED — future Development Acceptance |
| 22 | Suspension validity | Suspension does not extend original expiry. | UNVERIFIED — future Development Acceptance |
| 23 | No automatic restore | Suspended Grant does not automatically restore. | UNVERIFIED — future Development Acceptance |
| 24 | Terminal finality | Terminal Grant cannot reactivate. | UNVERIFIED — future Development Acceptance |
| 25 | Account restoration | Account restoration requires applicable Clearance Restoration Review. | UNVERIFIED — future Development Acceptance |
| 26 | Member isolation | One Role Member restriction does not affect other eligible members. | UNVERIFIED — future Development Acceptance |
| 27 | Role restoration | Role Reactivation applies Clearance Restoration Governance. | UNVERIFIED — future Development Acceptance |
| 28 | Scope restoration | Scope loss/regrant requires affected-target restoration validation. | UNVERIFIED — future Development Acceptance |
| 29 | Provider migration | Migration does not modify Customer-owned Grants. | UNVERIFIED — future Development Acceptance |
| 30 | Backend field omission | Unauthorized Sensitive Fields are absent from Backend responses. | UNVERIFIED — future Development Acceptance |
| 31 | Read/write independence | Read Authority does not automatically grant Write Authority. | UNVERIFIED — future Development Acceptance |
| 32 | Write-only | Write-only operation does not disclose protected values. | UNVERIFIED — future Development Acceptance |
| 33 | Unauthorized mutation | Unauthorized field mutation cannot succeed. | UNVERIFIED — future Development Acceptance |
| 34 | Bulk fields | Bulk/indirect writers validate every affected protected field. | UNVERIFIED — future Development Acceptance |
| 35 | Search/filter/sort | Query paths cannot reveal unauthorized protected data. | UNVERIFIED — future Development Acceptance |
| 36 | Inference prevention | Counts, aggregates and derived values prevent Sensitive inference. | UNVERIFIED — future Development Acceptance |
| 37 | Related data | Related Records and Histories retain independent protection. | UNVERIFIED — future Development Acceptance |
| 38 | Export loss | Clearance loss prevents new unauthorized downloads. | UNVERIFIED — future Development Acceptance |
| 39 | Cache/job freshness | Caches and jobs cannot reuse stale authority. | UNVERIFIED — future Development Acceptance |
| 40 | Secondary outputs | Notifications, errors and logs do not reveal unauthorized Sensitive data. | UNVERIFIED — future Development Acceptance |
| 41 | Approval boundary | Approval cannot create missing Clearance. | UNVERIFIED — future Development Acceptance |
| 42 | Reviewer boundary | Reviewer Authority does not create Sensitive Data Access. | UNVERIFIED — future Development Acceptance |
| 43 | Blind approval | Review without required lawful evidence is prohibited. | UNVERIFIED — future Development Acceptance |
| 44 | Final revalidation | Final execution revalidates Classification and Clearance. | UNVERIFIED — future Development Acceptance |
| 45 | Uncertain execution | Decision 09.08-A blocks unsafe execution and requires reconciliation. | UNVERIFIED — future Development Acceptance |
| 46 | Fixed Grant | New Fields do not enter fixed Grants automatically. | UNVERIFIED — future Development Acceptance |
| 47 | Dynamic Grant | Dynamic Clearance uses only authorized bounded eligibility. | UNVERIFIED — future Development Acceptance |
| 48 | Resource integration | New Resources use the Common Resource and Field Contract. | UNVERIFIED — future Development Acceptance |
| 49 | Source-free configuration | Supported Customer configuration requires no source-code change. | UNVERIFIED — future Development Acceptance |
| 50 | Missing integration | Missing integration never implies authorized Normal access. | UNVERIFIED — future Development Acceptance |

The final Development Acceptance must also cover every permitted/prohibited Clearance transition, Restoration Review boundary, fixed and Dynamic selector case, effective event ordering, concurrent expiry/revocation/termination/restoration, direct and indirect writers, exports, caches, jobs, alternate clients, and the approved whole-application quality gates.

## Group 11 — Integrated Commercial Acceptance

These 40 rows are the approved minimum Group 11 acceptance obligations. Each numbered row N corresponds to `G11-AC-NN` in `authorization-group-c-evidence.md`, which owns the detailed objective condition, negative case and authoritative Master reference. They remain UNVERIFIED unless separately supported by valid runtime evidence.

| # | Scenario | Expected outcome | Status |
|---:|---|---|---|
| 1 | Plan Families | Service Provider and Customer Plan Families operate under their approved subjects. | UNVERIFIED — future Development Acceptance |
| 2 | Shop Base Subscription | Independent Shop Base Subscription is prohibited. | UNVERIFIED — future Development Acceptance |
| 3 | Distribution Unit Base Subscription | Independent Distribution Unit Base Subscription is prohibited. | UNVERIFIED — future Development Acceptance |
| 4 | Combined Business Unit Capacity | Capacity permits any eligible Shop/Distribution Unit combination within the purchased allocation. | UNVERIFIED — future Development Acceptance |
| 5 | Future Business Unit coverage | Eligible future Business Units automatically receive Organization-wide commercial coverage. | UNVERIFIED — future Development Acceptance |
| 6 | Cross-Organization Mapping | A mapped Shop in another Organization receives no unauthorized commercial entitlement. | UNVERIFIED — future Development Acceptance |
| 7 | Development applicability | Development applicability restrictions cannot be bypassed. | UNVERIFIED — future Development Acceptance |
| 8 | New Module registration | New Module registration does not automatically grant Permissions to existing Roles. | UNVERIFIED — future Development Acceptance |
| 9 | Plan/Add-on composition | Base Plan and eligible Add-on composition follows explicit Entitlement rules. | UNVERIFIED — future Development Acceptance |
| 10 | Add-on compatibility | Incompatible Add-on purchases are prohibited. | UNVERIFIED — future Development Acceptance |
| 11 | Suspended/Deactivated capacity | Suspended or Deactivated Entities retain applicable capacity allocation. | UNVERIFIED — future Development Acceptance |
| 12 | Terminal capacity release | Terminal Closure releases applicable entity capacity. | UNVERIFIED — future Development Acceptance |
| 13 | Retained storage | Retained historical business data continues consuming applicable storage. | UNVERIFIED — future Development Acceptance |
| 14 | Concurrent capacity | Concurrent operations cannot exceed authorized capacity. | UNVERIFIED — future Development Acceptance |
| 15 | Storage exhaustion | Storage exhaustion does not delete customer data. | UNVERIFIED — future Development Acceptance |
| 16 | Downgrade over-allocation | Downgrade over-allocation follows approved safe policy. | UNVERIFIED — future Development Acceptance |
| 17 | Repeat Trial | Unauthorized repeat Trials are prohibited. | UNVERIFIED — future Development Acceptance |
| 18 | Trial conversion | Trial-to-Paid Conversion preserves identity and data. | UNVERIFIED — future Development Acceptance |
| 19 | Trial extension/expiry | Trial Extension and authoritative expiry behave correctly. | UNVERIFIED — future Development Acceptance |
| 20 | Grace cutoff | Grace Period cutoff is enforced independently of background-job delay. | UNVERIFIED — future Development Acceptance |
| 21 | Suspension validity | Suspension does not extend the contractual term. | UNVERIFIED — future Development Acceptance |
| 22 | Restoration restrictions | Restoration validates all effective restrictions. | UNVERIFIED — future Development Acceptance |
| 23 | Terminal Subscription | Terminal Subscription cannot be revived. | UNVERIFIED — future Development Acceptance |
| 24 | Renewal/amendment | Renewal and Amendment preserve immutable terms and prevent unauthorized overlap. | UNVERIFIED — future Development Acceptance |
| 25 | Partial Payment | Partial Payment and Outstanding Balance are correctly determined. | UNVERIFIED — future Development Acceptance |
| 26 | Duplicate Payment | Duplicate Payment Events do not create duplicate financial effects. | UNVERIFIED — future Development Acceptance |
| 27 | Uncertain Payment | Uncertain Payment does not permit unauthorized retry. | UNVERIFIED — future Development Acceptance |
| 28 | Revenue Models | Commission, Wholesale 2A, Wholesale 2B and Direct Sales calculate correctly. | UNVERIFIED — future Development Acceptance |
| 29 | Balanced Journal | Each Posted Financial Journal is independently balanced. | UNVERIFIED — future Development Acceptance |
| 30 | Journal immutability | Posted Financial Journal editing/deletion is prohibited. | UNVERIFIED — future Development Acceptance |
| 31 | Refund/Commission Adjustment | Refund and Commission Adjustment produce correct linked financial effects. | UNVERIFIED — future Development Acceptance |
| 32 | Settlement concurrency | Concurrent Settlement Requests cannot cause duplicate payouts. | UNVERIFIED — future Development Acceptance |
| 33 | Migration identity | Provider Migration preserves Customer identity and business data. | UNVERIFIED — future Development Acceptance |
| 34 | Migration capacity | Old/new Provider Capacity allocations change atomically. | UNVERIFIED — future Development Acceptance |
| 35 | Financial provenance | Historical financial obligations retain original commercial context. | UNVERIFIED — future Development Acceptance |
| 36 | Former Provider access | Former Provider retains no unauthorized current Customer access. | UNVERIFIED — future Development Acceptance |
| 37 | Provider expiry | Provider Subscription expiry does not cancel independent Customer Subscriptions. | UNVERIFIED — future Development Acceptance |
| 38 | Entitlement independence | Commercial Entitlement does not grant Permission or Sensitive Data Clearance. | UNVERIFIED — future Development Acceptance |
| 39 | Alternate paths | Clients, APIs, Jobs and alternate paths enforce equivalent requirements. | UNVERIFIED — future Development Acceptance |
| 40 | Integrated quality gates | Approved Backend/Frontend coverage, Security and integrated E2E requirements are satisfied. | UNVERIFIED — future Development Acceptance |


## Reproduction

The repository provides a read-only preflight at `scripts/check-auth25-runtime.sh`. It checks backend installation stage, frontend reachability and (when supplied) PostgreSQL database identity before any browser test starts. Foundation and populated modes must be run in separate process/database sessions; they must never share a mutable database.

1. For foundation, use a fresh disposable database whose installation stage is `setup_required`; run `E2E_BACKEND_URL=... E2E_BASE_URL=... DB_HOST=... DB_DATABASE=... DB_USERNAME=... DB_PASSWORD=... scripts/check-auth25-runtime.sh foundation`.
2. For populated, use the separately prepared `cbms_group_eb_fresh` database whose installation stage is `ready`; run the same command with `populated`.
3. Start Laravel on the selected backend URL with `APP_KEY`, `SESSION_DRIVER=file`, `CACHE_STORE=array`, `LOG_CHANNEL=stderr`, `LOG_LEVEL=debug`, the selected test database, and `CBM_SETUP_CODE_SHA256` matching the synthetic setup secret.
4. Start Next.js on the selected frontend URL with `BACKEND_URL` set to the same backend URL.
5. Run:

```sh
cd frontend
E2E_BASE_URL=http://127.0.0.1:3001 \
E2E_BACKEND_URL=http://127.0.0.1:19000 \
E2E_SETUP_SECRET='auth25-e2e-secret-0123456789-abcdef' \
npm run test:e2e
```

The suite is serial and uses one worker because the setup scenarios intentionally progress one isolated installation through its lifecycle. It must not run concurrently against the same disposable database.

## Cross-impact finding

`frontend/next.config.ts` uses `BACKEND_URL` for the `/api/:path*` rewrite and falls back to the loopback development backend only when the environment variable is absent. Browser requests remain same-origin from the frontend, so cookies and CSRF tokens are handled by the browser and Laravel remains authoritative for authentication and authorization. The rewrite is a fixed path rewrite, not a user-controlled proxy target. Production deployments must provide `BACKEND_URL`; no production endpoint is embedded.
