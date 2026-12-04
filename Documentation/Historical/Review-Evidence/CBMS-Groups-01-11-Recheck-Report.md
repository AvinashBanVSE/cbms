# CBMS — Groups 01–11 second-pass documentary audit

**Verdict: improved, integrity-verified documentary candidate; exhaustive final approval traceability and live-repository verification remain pending.**

## Scope and authority

This second pass reopened the actual original 18-file ZIP and the first revised 18-file ZIP; it did not rely on the earlier summary as the artifact. It inspected the current Master, related normative sections, supporting documentation, actual lifecycle tables and scenario registers, and earlier closure-report extracts. The approved consolidated Group 11 decision text and 11.14-A in the conversation govern the commercial corrections. The available prior Group 01–10 closure reports are evidence of the earlier work and contain useful excerpts, not a complete substitute for the exact original Owner-approved numbered decisions. Original and first revised ZIPs are unchanged. This review is documentary only; no live OpenHands Git, source code, runtime, database, protected tests or contract-check script was accessed or executed.

## Further corrected cross-impact defects

The first revised ZIP still contained stale requirements outside the main Group 11 section. The second pass corrected the following 23 targeted textual findings in Master and the architecture map; these are correction locations, not a count of missing approved rules. In particular the structural snapshot mechanism is preserved, with Mapping reactivation independently governed by §12.6. The migration reconciliation preserves the existing whole-provider service-continuity provision in §16.4, and does not add a new migration authority. The infrastructure exclusion is limited to the approved customer-facing quota boundary; internal cost allocation remains separate.

1. §3.34 — remove obsolete Ownership Link lifecycle
2. §13.1 — remove Ownership Link Lifecycle from operational lifecycle list
3. §13.1 — clarify informational ownership independence
4. §3.38 — distinguish snapshot restoration from Mapping eligibility
5. §13.7 — reconcile Mapping reactivation and snapshot safeguards
6. §19.34 — remove obsolete ownership authority purpose
7. §19.54 — remove mandatory explicit commercial coverage assignment
8. §19.58 — reconcile optional mobile identifier
9. §20.13 — reconcile example with §12.6
10. §20.14 — reconcile Mapping example
11. §20.15 — remove implication of selected commercial coverage
12. §20.16 — align account example with optional mobile and verification
13. §6.5 — integrate commercial migration without changing structural identity
14. §16.1 — align scope and preserve Provider continuity
15. §16.2 — use exact migrating business boundary
16. §16.3 — reconcile commercial and authorization effects
17. §19.28 — reconcile migration invariant
18. §20.9 — align migration example
19. §14.4-A — narrow infrastructure exclusion to approved quota boundary
20. Architecture map — distinguish structural restoration from Mapping reactivation
21. §13.6 — clarify historical ownership snapshot only
22. §15.9 — distinguish prohibited administrative self-recovery from permitted self-service
23. §14.7-A — make accepted non-payment activation conditions explicit

## Group-by-group evidence and review boundary

| Group | Actual authoritative sections reviewed | Selected substantive requirements checked | Prior closure evidence consulted | Result |
|---|---|---|---|---|
| 01 | §§12.1–12.13, 3.38, 13.7, 20.13–20.14 | Recipient-only acceptance; Pending/Active/Rejected/Withdrawn/Expired/Deactivated/Terminated; fixed validity, no pause, independent termination, both endpoints Active/eligible for reactivation; snapshot causation; receiver acceptance. | `Pasted text(20261202-114454).txt` | Reviewed against available baseline; exhaustive original-rule traceability not established |
| 02 | §§3.15, 5.3–5.3.1, 6.5, 13.1, 13.6, 19.34–35 | Independent Owner and Ownership IDs, at least one valid Owner, Main Portal-exclusive writes, governed read, informational registry with no lifecycle or authority; historical snapshots do not overwrite Ownership. | `Pasted text(20261202-131053).txt` | Reviewed against available baseline; exhaustive original-rule traceability not established |
| 03 | §§3.15.1–3.15.8, 15.1, 19.58, 20.16 | Shared User Master, exclusive Main/Provider/Customer bindings, separate accounts and contact identifiers for each Organization, optional mobile and no cross-context account reuse. | `Pasted text(20261202-132700).txt` | Reviewed against available baseline; exhaustive original-rule traceability not established |
| 04 | §§15.11.1–15.11.8, 15.1 | Central OTP; password floor/history; mandatory Email, optional Mobile/Username; User Code; restricted setup; TOTP; Desktop/Mobile activation; idle/absolute/access-token defaults; unified setup persistence. | `Pasted text(20261202-170332).txt` | Reviewed against available baseline; exhaustive original-rule traceability not established |
| 05 | §§15.2, 15.9, 15.12.1–15.12.8 | Designated account independence from ownership; Pending Verification/Active/Locked/Suspended/Deactivated/Terminated; protected Main Owner console; separate self-service/administrative recovery; no state restoration by recovery; lockout protection. | `Pasted text(20261202-183657).txt` | Reviewed against available baseline; exhaustive original-rule traceability not established |
| 06 | §§9.5.1–9.5.2; policy D4 | Resource/Action/Permission distinct, valid combination; Normal/Sensitive categories; global inactive emergency freeze and separate assignability; independent Roles/Templates and no automatic grants. | `Pasted text(20261202-200803).txt` | Reviewed against available baseline; exhaustive original-rule traceability not established |
| 07 | §§7.9, 8.4–8.9; policy D2 | Operational/Admin Delegation, independent source ceiling, no redelegation, exact lifecycle and restoration review, scope independence and 16-point standard. | `Pasted text(20261202-205936).txt` | Reviewed against available baseline; exhaustive original-rule traceability not established |
| 08 | §§8.10–8.16; policy D1 | Independent Direct Deny governance, parent-bound narrower Deny Exceptions, selector restrictions, current eligibility, terminality, Mapping-only independent record binding. | `Pasted text(20261202-215738).txt` | Reviewed against available baseline; exhaustive original-rule traceability not established |
| 09 | §§11.6–11.15, 11.13-A; policy D3 | Optional approval, independent authority, source precedence, reviewer restrictions, frozen requests and authoritative uncertain outcome reconciliation. | `Pasted text(20261202-231316).txt` | Reviewed against available baseline; exhaustive original-rule traceability not established |
| 10 | §§11.16–11.23 | Field-centric classification Normal/Sensitive, strongest applicable protection; complete applicable clearance grant; no implicit grant/management; restoration review independent of configured approval; safe reviewer projections and indirect-disclosure controls. | `Pasted text(20261203-072817).txt` | Reviewed against available baseline; exhaustive original-rule traceability not established |
| 11 | §14 and §§3.39–3.47, 6.5, 16, 19.54, 20.15 | Two families, unified coverage, typed entitlements, trial, renewal, storage, financial architecture and 11.14-A. Exact 11 transition sets compared to supplied consolidated decisions; verified 176 unique rows and 40 scenario records; row existence is not full semantic acceptance. | `Pasted text(20261203-183243).txt` | Reviewed against available baseline; exhaustive original-rule traceability not established |

The earlier `CBMS-Groups-01-11-Review-Report.md` contains the first-pass Group 11 cluster map and detailed 11.14-A references. Its artifact hashes apply only to the first revised ZIP; the manifest below governs the second-pass ZIP. The 722 approval count (710 + 12) is preserved, not represented as 722 independently verified original rules. Earlier Groups 01–10 do not acquire new approval status by this audit.

## Executed structural checks

| Check | Actual result |
|---|---|
| ZIP CRC, exact relative-path inventory, unique entries, byte equality with corrected working copy | PASS — 18/18 |
| Original vs second revised file comparison | 7 changed, 11 byte-identical |
| First revised vs second revised | 2 files changed |
| Group 11 exact approved adjacency matrices (ten adjacency lists plus Financial Period Open/Closed matrix) | PASS — 11 lifecycles, 52 states, 88 allowed transitions; complete matrix section unchanged from first reviewed candidate |
| Lifecycle evidence keys | 176 unique combinations, 11 × LC01–LC16; documentary review status preserved, not 176 independently accepted PASS results |
| Integrated acceptance detailed records and browser rows | 40/40 each; all runtime UNVERIFIED |
| Direct §-prefixed numeric section-reference token scan across Markdown/HTML | 536 matched tokens; each has a corresponding Master heading. This is syntactic existence only, not full semantic traceability or expansion of every reference range. |
| Known obsolete normative expressions (explicit coverage assignment, Ownership Link Lifecycle, contradictory Financial Period initial state, nonexistent §14.16, obsolete group deferral) | Specified pattern scan PASS in Master; corrected cross-impact passages inspected |
| Snapshot diff whitespace check | No diagnostic output; `git diff --no-index --check` exit 1 because the snapshots differ |
| Contract manifest | Preserved byte-for-byte; freshness not verified |
| Live repository contract check, code conformity, runtime/security/browser/coverage | NOT RUN; required sources unavailable |

## Final second-pass artifact manifest

ZIP: `CBMS-Groups-01-11-Rechecked-Documentation.zip` — 344,007 bytes; SHA-256 `95b7cf1c76a1ed0edb4c19d2d5dd8cfde88de6e21cdecab5ada392185ad9fba6`.

| Relative path | Bytes | SHA-256 | Relative to original export |
|---|---:|---|---|
| `AGENTS.md` | 7065 | `40280df49fa96367b30b36dbbdd6d1ed9d6d39a0ff072302652514ff4fbcea22` | Unchanged |
| `Instructions.md` | 11657 | `e0b8028bc517831c85f999a8d6eeb62687fe60e73491fe347eea4f95ceedd659` | Unchanged |
| `docs/group-a-core/CBM_MASTER_BUSINESS_AND_ARCHITECTURE_DECISIONS..md` | 720762 | `9e93bf9ae6cc504232bac0c2b4a37d71e0b75a15f64c9e8b05f4e06e292abe6d` | Revised |
| `docs/group-a-core/agent-contracts.md` | 110497 | `dbaae120f1545bb5c57e6450df73101e4ac2007896c94ce1b50f21061726c87d` | Revised |
| `docs/group-a-core/agent-contracts.sha256` | 19503 | `46033770b5b6ab6c0cb70b6305d785fb372397f3c16fb43e71f9405feeaa2b5c` | Unchanged |
| `docs/group-a-core/authorization-development-backlog.md` | 66877 | `c469a7dcc115635da6763ab6109613db00d81b072d54bd34f085df3d3d8113ba` | Revised |
| `docs/group-a-core/authorization-policy-decisions.md` | 13558 | `5ccf57568ff9231b37aa6fe07577ef589f6eb2d8245e08f0422ecc16a2aaef55` | Unchanged |
| `docs/group-b-technical/architecture-map.html` | 19520 | `8e277802e38101daca3e577f099374f4661958167d45a740c32f41188bc27830` | Revised |
| `docs/group-b-technical/entity-authorization-development-plan.md` | 16130 | `0354823ed9e5ab2ea03eb390d5a3917340e3fc01f8526f745a3b901c34c79f92` | Unchanged |
| `docs/group-b-technical/entity-role-api.md` | 36309 | `c02785cd5bc885a6b0f292b6e1e31392c903f6831dd757cf21a7243d365a4fcf` | Revised |
| `docs/group-c-verification/auth-25-browser-acceptance-matrix.md` | 25199 | `02fb4b9059376b03ad5a13e77b3520278359621f908bc8f896bb17a0f9527c0f` | Revised |
| `docs/group-c-verification/authorization-group-a-auth11-matrix.md` | 31344 | `432cf547605dd7133aa80792be06bf24742bf9e84b6a5e2d90a499dd1c3a739f` | Unchanged |
| `docs/group-c-verification/authorization-group-c-evidence.md` | 59210 | `2ffc9716e95519caba4ac9e9e53be54ae82c3700e80b2cab0b5836807bc35d5d` | Revised |
| `docs/group-c-verification/authorization-notification-event-matrix.md` | 14636 | `e3f8022e72ee15f5677517a4c3ad047f0de977d687a112ff619630150d67a201` | Unchanged |
| `docs/group-c-verification/resource-field-classification-inventory.md` | 7864 | `f5bad72a1de7ea27a9b5d2d32ec806e29b9dc25a469b8211eff56615e82b2fa9` | Unchanged |
| `docs/group-d-proposals/authorization-communication-dec2-proposal.md` | 12187 | `479e20173811af6bf0aa03d1b1c3cf5f49ae329dc190add1fa07ef161c1fedc2` | Unchanged |
| `docs/group-d-proposals/authorization-owner-governance-dec1-proposal.md` | 14040 | `0681db37784da917121be4281cfdb47deb1036c0e89890ff230aaa89eef3a8c6` | Unchanged |
| `docs/group-d-proposals/ownership-mutation-proposal.md` | 3293 | `523af85dbd7360e953c3fb311aa571a7fef7a800f3b69e9d71c212002dece367` | Unchanged |

## Residual acceptance conditions

- The exact final original numbered approval texts for all Groups 01–11, including the original 710 Group 11 rules, are not available as a complete, authenticated source corpus. Prior agent reports and historical roadmaps cannot establish exhaustive literal or semantic coverage of unseen requirements. Reconcile the complete sources against the actual final documents; flag each missing source or genuine unresolved decision precisely. No unsupported 100% completion is claimed.
- The actual OpenHands working tree and contract script must be checked before applying the candidate. The generated checksum manifest remains unchanged; do not claim freshness or change the verification mechanism to force a pass. The candidate does not include code, source tests, or Git history.
- The 176 lifecycle evidence rows and 40 future scenarios are present. Their existence and valid numeric section references do not independently prove every approved actor, precondition, exception and security implication; complete semantic traceability is still required.
- Intentionally deferred implementation/production choices remain deferred. No Group 12, application development, Git commit, push, or runtime acceptance is authorized.

**Stage 2 conceptual progress remains 11/14 (78.57%). Final documentary acceptance is PENDING. The second-pass ZIP is a candidate only and supersedes the first revised ZIP for further review, not the approved live repository.**
