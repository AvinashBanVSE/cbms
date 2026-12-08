# CBMS — Group 11: Module Availability, Subscription and Commercial Architecture

**Status:** Current approved commercial requirements; complete requirement-level traceability before implementation. Concept approval is not implementation acceptance.

**Authority:** [Master §14](../Master/CBM_MASTER_BUSINESS_AND_ARCHITECTURE_DECISIONS..md#14-subscription-plans-entitlements-and-billing) and the current Group 11 contract.


**Initial provisioning cross-impact.** Apply [Master §15.13](../Master/CBM_MASTER_BUSINESS_AND_ARCHITECTURE_DECISIONS..md#1513-initial-administrative-authority-default-administrative-roles-and-business-entity-provisioning-governance-approved) and the existing Group 11 capacity rules. Initial Provider/Customer accounts and any new unit administrator account consume applicable User Capacity according to the existing account-state contract; reuse of an eligible existing Organization account does not create another account allocation. Distributor/Shop consumes the existing combined Business Unit pool. Validate applicable capacity and roll back unsuccessful creation; no new free allowance or per-unit subscription, no fabricated payment or entitlement. Commercial activation and administrative/account readiness remain independent. The protected Super Administrator may manage all eligible commercial operations without ordinary permission/scope/approval limits, not bypass commercial transaction integrity.

## 1. Approved decision inventory

Apply Decisions 11.01–11.14 and 11.14-A, including the complete commercial lifecycle, financial-period and integrated acceptance requirements. The contract defines eleven lifecycle inventories; all applicable lifecycle and operation checks are mandatory.

| Decision | Approved subject |
|---|---|
| 11.01 | Two Subscription Families and commercial subjects |
| 11.02 | Organization-wide Coverage |
| 11.03 | Product, price, policy, storage and catalogue governance |
| 11.04 | Module availability and catalogue integration |
| 11.05 | Add-ons |
| 11.06 | Typed Entitlement and Capacity governance |
| 11.07 | Trials |
| 11.08 | Subscription and Add-on lifecycle, grace and restoration |
| 11.09 | Renewal, upgrade, downgrade and amendment |
| 11.10 | Invoice, payment, allocation and reconciliation |
| 11.11 | Commercial revenue models and Provider Agreements |
| 11.12 | Ledger, settlement, payout and recovery |
| 11.13 | Service Provider migration and continuity |
| 11.14 | Integrated commercial architecture |
| 11.14-A | Financial Period initial state and governance |

## 2. Decision 11.01 — Two Subscription Families

- Exactly two initial base Subscription Families: Service Provider, for an eligible Sub-Portal; Customer, for an eligible Organization.
- A Distributor (Distribution Unit) or Shop has no separate base Subscription, independent base plan or separate trial. Shop is the current business entity terminology; the commercial Business Unit concept is not a new business entity or separate account context.
- Customer Business Unit capacity is combined: every eligible Distributor or Shop counts as one unit, in any mixture. Do not impose a mandatory separate per-type capacity allocation.
- One effective base Subscription per applicable commercial subject; many eligible versioned plan products per family can exist. An add-on, order or scheduled change does not constitute a second effective base Subscription.
- Distinguish Commercial Account, subscription subject, purchaser, billing party, payer and beneficiary. Do not assume they are identical solely because they relate to the same contract.
- Service Provider customer capacity is distinct from Organization Business Unit capacity. Neither creates the other.

## 3. Decision 11.02 — Organization-wide Coverage

- An eligible Organization Customer Subscription covers the Organization and its eligible current and future structurally related Business Units within its combined purchased capacity and other applicable eligibility. No mandatory per-unit commercial assignment.
- Coverage is independent of module type applicability, purchased feature, local module configuration, authorization, classification and data protection. Disabling a module does not release structural Business Unit capacity.
- Mapping, Ownership, user association and Provider relationship cannot transmit coverage across Organizations. Independent commercial contexts remain independent.
- Service Provider entitlements apply to the eligible Provider context; do not automatically apply them to the Customer context or vice versa. Preserve contracts/history while resolving current eligibility server-side.

## 4. Decision 11.03 — Commercial catalogue, prices, policies and storage

### 4.1 Product, price and policy

- Common database-backed catalogue for supported base products and Add-ons across the two families. Stable independent product identities; supported entitlements, feature/module references, quantity/capacity and compatibility are defined by the common architecture.
- Product identity/version, Price Book/price and Commercial Policy/versions are independently governed. A product can have multiple eligible prices determined by currency, amount, billing interval, validity and explicit eligibility.
- Resolve the eligible price under the approved rules; missing or conflicting applicable prices must fail rather than accept an arbitrary client-supplied price or invent a price.
- Runtime configuration may select supported commercial terms but may not introduce executable scripts, unsupported calculation algorithms or new executable module behavior.
- Published substantive terms are immutable. Material changes require a new eligible version; preserve the historical accepted product, price and policy snapshots. Do not automatically reprice existing contracts. Renewal and amendment are separately governed.
- Main Portal controls the common catalogue, platform guardrails and Service Provider plans. Authorized Sub-Portal governance may configure its eligible Customer plans/prices within Main Portal bounds; Service Provider plan authority is exclusive to Main Portal. Commercial model agreement limits apply independently.
- Distinguish current sale eligibility from validity of an existing accepted contract. No catalogue lifecycle operation silently cancels, suspends, expires or rewrites an existing Subscription or Add-on.

### 4.2 Unified customer-facing storage

- Unified storage capacity combines attributable logical database bytes and file bytes; measure them independently, aggregate for the purchased cap and do not double count.
- Customer storage includes the Organization and its applicable Business Units. Service Provider and Customer usage are independently attributed. A shared physical database's total size is not an individual tenant's usage or cap.
- Retained persistent archives count as applicable storage. Renewal, migration or restoration does not reset actual usage. A physical copy or shared infrastructure must not cause improper cross-context counting.
- Exclude CPU, RAM, I/O, database connections, queues, backups, logs and general infrastructure overhead from the unified customer-facing storage capacity. Infrastructure usage and cost require separate monitoring/accounting.
- Enforce growth against approved limits, with server-authoritative measurement/reservation, concurrency-safe allocation, failure release and reconciliation. Do not delete records, shut down the entire application or disable all historical reading merely because storage capacity is reached.
- Permit independently authorized cleanup, renewal, upgrade, security and recovery actions as applicable. New modules must integrate into the central measurable, attributable, controllable and understandable capacity framework.

### 4.3 Catalogue lifecycle and versioning

Catalogue product states: Draft, Active, Inactive, Archived. Initial Draft. Archived terminal. Current new sale eligibility requires Active and eligible published terms. Renewal eligibility is a separate rule; do not infer it from sale eligibility alone. View all states under independent authorization. Edit substantive unpublished Draft terms only; create a new version for material published changes. Create new versions in eligible Draft/Active/Inactive context; copying a product creates a new identity and does not revive old contracts or invalid prices. Do not deactivate a parent product merely by creating a draft version. Govern permitted non-substantive metadata independently. Archival requires applicable authority, impact review/confirmation, history and audit. No destructive hard deletion of applicable historical catalogue records. Pending actions revalidate current conditions, including Group 09 uncertain execution safeguards.

Catalogue Version states: Draft, Published, Discarded. Initial Draft; Publish or Discard from Draft. Published and Discarded are terminal version lifecycle outcomes; publishing another version does not rewrite the original version.

## 5. Decision 11.04 — Module Availability and common catalogue integration

- Stable development-defined Module identity and supported Business Entity types (one or more). Runtime configuration cannot expand a module to unsupported types or invent executable features.
- Development defines module/resource/action/permission identities, supported applicability, dependencies and core/commercial/feature semantics. Runtime governs applicable values and availability within those boundaries.
- Main Portal has global per-entity-type module control, including a veto; independently authorized per-business inherit/grant/restrict controls require exact target, reason, applicable validity and audit and cannot bypass global or stable boundaries.
- Service Provider may govern eligible commercial plan offerings within approved limits, not acquire Customer internal operational authority.
- Customer coverage is Organization-wide but module availability can be type-specific. Authorized local Organization/Business Unit configuration may enable/disable the applicable module within purchased and global restrictions; cannot activate an unpurchased or globally restricted module.
- Separate module availability, feature entitlement, capacity and local configuration. Specify the scope, inheritance and future behavior of applicable controls. No automatic inclusion of a new Module except an approved bounded future-inclusive contract.
- Module changes do not change business identity, ownership, hierarchy, Mapping, account context, scope or permissions. Preserve historical data/terms, versioned dependency and entitlement impact; disabling preserves existing records.
- All new Modules, Resources, Actions and Permissions use common development-controlled DB registration and stable UUID v7 identifiers. Resource–Action binding is explicit, not every possible combination. New catalogue entries grant no automatic Role/User/Template authority.
- Permission Category (Group 06) and data classification (Group 10) are independent. Apply Group 09 Approval, Group 10 protection and common authorization on all paths. Review cross-impact before substantive changes.

## 6. Decision 11.05 — Add-ons

- Four supported Add-on types: capacity, feature, usage and service. Use common versioned DB catalogue and engine, stable identity and explicitly supported entitlements; no unsupported bundles or executable scripts.
- Add-ons may be eligible for one or both Subscription Families according to explicit compatibility. Customer Add-ons belong to the Organization Subscription context, not independent Shop/Distributor base contracts; apply within eligible same-Organization boundaries without treating that as an entity-to-entity transfer.
- Cross-Organization entitlement through ownership, mapping, structure, account association or Provider relationship is prohibited. Provider and Customer Add-ons remain independent.
- Enforce eligibility, compatible product/version, supported composition, quantity/max limits and stacking. Do not double count a Boolean feature or combine incompatible terms. An Add-on cannot bypass global availability, current contract validity, authorization or other independent restrictions.
- Distinguish dependent Add-ons requiring an eligible base from independent eligible one-time service Add-ons. Recurring Add-ons ordinarily align billing with the eligible base; other supported and authorized billing terms remain separate. One-time service is not automatically a recurring entitlement.
- Apply validity, accepted terms, applicable proration, cancellation and renewal rules. Default Add-on cancellation/change reduction at next renewal; immediate alternatives require explicitly authorized applicable terms.
- Recheck compatibility at base change, renewal and migration. Resolve incompatible existing Add-ons explicitly, not by silently deleting contracts, resetting usage or double granting included features.

## 7. Decision 11.06 — Typed Entitlements and Capacity

### 7.1 Entitlement resolution

- Central typed DB entitlement catalogue: stable independent entitlement ID, supported type, unit and context; Boolean, Integer, Decimal and controlled String values as supported.
- Development defines supported composition semantics; runtime configures approved values. Supported composition includes additive, maximum, Boolean, exclusive or replacement semantics as applicable. No executable arbitrary formula or script.
- Effective Entitlement Resolution evaluates applicable current base Subscription lifecycle, Trial/Grace policy, valid compatible purchased Add-ons, authorized overrides, effective time/validity, composition and current independent restrictions. Entitlement is not a Permission, Scope, Delegation, clearance or approval.
- Distinguish zero, unlimited, not applicable and missing. Missing is not unlimited. Unlimited capacity does not bypass business, security, module and authorization constraints.
- Expose purchased, consumed and available capacity under the applicable measurement and scope rules. Keep Provider customer capacity independent of Customer Business Unit capacity.

### 7.2 Capacity count and enforcement

| Item | Required count boundary |
|---|---|
| Business Entity capacity (Provider Customer and Customer Business Unit, independently applicable) | Apply [Master §14.5-A](../Master/CBM_MASTER_BUSINESS_AND_ARCHITECTURE_DECISIONS..md#145-a-capacity-lifecycle-and-over-allocation-1106): committed valid Draft, Pending Verification, Active, Suspended and Deactivated consume; Closed releases the applicable entity allocation; uncommitted preparation is not consumption |
| User Account | Pending Verification, Active, Locked, Suspended and Deactivated accounts count under the applicable capacity rule; Terminated releases account capacity |
| Desktop | Count successful eligible activation only; failed attempts do not consume capacity |
| Storage | Retained attributable persistent logical data/files continue to count |

- Apply hard/soft or explicitly authorized overage policy as supported. No implicit entitlement to exceed a hard limit and no unaccepted overage charges.
- For downgrade/changes resulting in overallocation, reject or apply an expressly supported controlled transition. Overallocation is derived, not a new lifecycle state. Prevent unauthorized further growth and preserve existing data/objects; do not delete records, terminate arbitrary users or choose arbitrary objects to fit the limit.
- Enforce on backend across normal and alternate paths. Reserve/release atomically with concurrency-safe capacity checks, failure handling and reconciliation. Maintain actual usage across migration and renewal. Apply [Master §14.5-A](../Master/CBM_MASTER_BUSINESS_AND_ARCHITECTURE_DECISIONS..md#145-a-capacity-lifecycle-and-over-allocation-1106) for finite operation-specific reservations, conversion on verified commit, uncertain-outcome fencing, no double-counting and independent release boundaries (AR-04).
- Future capacity integrations use the same measurable, attributable, enforceable and understandable contract; infrastructure metrics remain separate.

## 8. Decision 11.07 — Trial governance

- Trial support is configurable for eligible products of either Family; configurable duration and full/subset entitlements within approved terms. New Sub-Portal/Organization provisioning without a valid selected regular Base Plan requires the applicable configured initial Trial offering under [Master §14.8](../Master/CBM_MASTER_BUSINESS_AND_ARCHITECTURE_DECISIONS..md#148-trial-and-initial-commercial-activation-1107) (AR-01 revised). No independent Distributor/Shop trial.
- Trial eligibility is associated with the relevant entity and Family; generally once, except an explicitly authorized eligible repeat. Changing owner, administrator, user, name, plan or Provider does not reset eligibility. Distinct eligible Organizations are not denied merely because the same owner exists.
- Trial activation is an explicit commercial operation. The sole automatic initial selection/activation is the authorized initial onboarding rule in [Master §14.8](../Master/CBM_MASTER_BUSINESS_AND_ARCHITECTURE_DECISIONS..md#148-trial-and-initial-commercial-activation-1107): establish the selected real Trial before allocating the first required User, inside the IAP atomic boundary. No automatic activation on login or other identity/account changes. Use authoritative server time and enforce actual cutoff regardless of worker timing. Administrator Plan choice and conversion follow existing accepted terms, payment/activation conditions and independent eligibility; no indefinite Trial or separate administrative allowance.
- Eligible paid Add-ons may coexist where the approved terms permit; purchasing an Add-on does not by itself convert the base trial to paid.
- Trial extension is an authorized operation before expiry, subject to applicable eligibility, permitted duration/count, reason and audit. No indefinite automatic trial or revival of an expired trial.
- Trial-to-paid conversion may be immediate or scheduled under approved terms, without overlap; preserve identity, data, actual usage and trial history. Evaluate capacity/overallocation, Add-on compatibility and applicable accepted terms.
- Expiry is final for that instance. A subsequent eligible commercial arrangement is independent. Do not automatically delete data, terminate accounts or prevent independently authorized purchase/recovery management solely because trial ended.
- Activate only on authoritative verified payment or other approved conditions, not client-side success. Enforce atomicity, idempotency and concurrency safety.

## 9. Decision 11.08 — Subscription and Add-on lifecycle

### 9.1 Subscription

States: Pending Activation (initial), Trial, Active, Grace Period, Suspended, Cancelled, Expired. Cancelled and Expired are final for that instance. See §16 for complete transition sets.

- View all states subject to authority. Initial activation from Pending Activation requires applicable accepted terms and verified payment or approved activation conditions. Trial extension and conversion operate on eligible Trial instances.
- Usage is determined by actual state, applicable term validity, Trial/Grace policy and independent restrictions. Suspended is restricted according to approved rules; do not assume unrestricted use.
- Renew eligible Active/Grace terms, with supported Suspended policy; a renewal creates a new logical term/instance with accepted immutable terms, not revival of a terminal one. A new term from Grace is not a Grace → Active transition on the old term.
- Suspend eligible Trial/Active/Grace; restore a Suspended term only to its still eligible Trial, Active or Grace state without resetting the original validity or inventing a new grace window. Restore only after all independent restrictions are satisfied; payment alone does not clear unrelated restrictions.
- Cancel eligible nonterminal terms immediately or on the approved effective schedule; retain current eligibility until scheduled cancellation actually takes effect. Turning off automatic renewal is not itself cancellation. Do not revive a Cancelled/Expired instance. No overlapping effective base terms or automatic deletion.
- Grace is configurable; DEV default **7 calendar days**, with explicit start/cutoff and approved full/restricted/read-only access policy. Trial grace only when expressly supported. Enforce time cutoff regardless of worker delay. Past Due is an Invoice condition, not an automatic Subscription state transition.
- Suspension does not pause or automatically extend validity. Any independent approved extension/compensation is separately governed.

### 9.2 Add-on

States: Pending Activation (initial), Active, Suspended, Cancelled, Expired. Cancelled and Expired final. See §16 for transitions.

- Activate and use only under approved compatible eligibility, accepted terms, current validity and applicable base restrictions. A base restriction may affect effective use without automatically mutating the Add-on lifecycle state.
- Preserve independent Add-on validity, approved trial/grace applicability and independent service rules. Do not use Add-on validity to bypass base restrictions or extend base validity.
- Suspension/restoration/cancellation/expiry are independent eligible operations. No terminal revival, destructive deletion or double counting.

## 10. Decision 11.09 — Renewal, Upgrade, Downgrade, Amendment and Cancellation

- Govern manual and eligible automatic renewal under the common commercial contract, stable identities, versioned accepted terms, explicit consent/mandate and effective time. Advance renewal must not truncate the current term.
- Renewal establishes new immutable contractual terms with lineage. Apply approved renewal pricing/policy protection, promotional conditions and billing anchor separately from activation. Do not retrospectively authorize old transactions under new terms.
- Defaults: base upgrade immediate; base downgrade next billing cycle; Add-on increase immediate; Add-on decrease next renewal; cancellation end of term. Explicit supported alternative timing requires authorized applicable terms.
- Compare all relevant entitlements, actual usage/capacity, Add-on compatibility and restrictions. Revalidate scheduled changes at effective execution. Use the approved overallocation rules rather than deleting data or silently removing authority.
- Preserve compatible Add-ons under accepted terms; explicitly resolve incompatible ones and avoid duplicate feature entitlement or duplicate charge when an Add-on becomes included in the base.
- Eligible proration is supported where approved, not universally mandatory. Preview charge, credit, adjustment and rounding; never impose an unaccepted charge.
- Handle scheduled-change conflicts, withdrawal before effective time and failed changes safely. Failure preserves prior eligible terms and history, not unauthorized extension, overlap, double capacity or automatic deletion/termination.

## 11. Decision 11.10 — Order, Invoice, Payment, Allocation and Reconciliation

### 11.1 Commercial records and invoice

- Commercial Order, Invoice, Payment Attempt, Payment, Payment Allocation, Refund/Reversal/Chargeback, Reconciliation and Financial Ledger are independently identifiable records with stable identities and explicit context; apply the exact Master §14.7–14.7-A definitions. A Payment Attempt is not verified Payment or allocation merely because initiated.
- Group invoice items only under compatible seller/issuer, currency, billing and tax context. Preserve quantities, prices and applicable product/price/policy/contract snapshots. Purchaser, payer, billing party and beneficiary remain distinguishable.
- India-only INR commercial context and common approved precision/rounding rules. Do not treat a collection route as proof of legal issuer or revenue owner.
- Invoice lifecycle: Draft, Open (the Issued/Open label in Master §14.7 and §14.14-B), Partially Paid, Paid, Past Due, Void, Uncollectible; exact transition sets in §16. Open and Issued/Open denote the same state, not separate states. Void terminal. Uncollectible can only proceed through eligible authorized reopen semantics, not directly to Paid. Past Due takes precedence over Partially Paid when applicable. Zero-payable invoice may issue and become Paid atomically with both historical events preserved. No direct Paid → Void; apply applicable legal eligibility.
- Issued invoice substantive records are immutable; corrections use separately authorized linked adjustments/credit/debit notes. Preserve historical issue, allocation and adjustment evidence.

### 11.2 Payment attempts and authoritative outcome

- Support configured eligible payment methods/gateways through a common contract, with unique payment attempt and context binding. Do not infer payment solely from a screenshot, client success or unverified callback.
- Payment lifecycle: Initiated, Processing, Successful, Failed, Reversed/Refunded (full reversal/refund only). Failed and full Reversed/Refunded are final attempt outcomes. A partial refund does not change a Successful payment into the full reversal state. Dispute/chargeback alone is not automatic reversal.
- Uncertain outcome remains Initiated/Processing as appropriate; no invented business state, false terminal failure, blind retry or duplicate attempt. Apply Group 09.08-A authoritative reconciliation rules.
- Verify authoritative gateway/bank or eligible approved manual/offline evidence, payment amount, currency, context, reference and integrity. Verify callback/webhook authenticity, protect against replay and enforce idempotency.
- Payment confirmation and invoice allocation are separate from commercial activation. Activation still requires independently eligible accepted terms, approvals and applicable conditions.

### 11.3 Allocation, refund and reconciliation

- Many eligible payments may allocate to one Invoice and one eligible Payment may allocate to multiple compatible Invoices. Use explicit exact eligible allocations; prevent duplicate allocation and overapplication. Excess remains unallocated under approved rules.
- Refund, reversal and chargeback are distinct linked events; distinguish partial/full, approval, instruction and authoritative confirmed outcome. Do not rewrite the original payment or invoice record to erase the event.
- Invoice/payment/settlement reconciliation are independently governed; validate bank/gateway/manual evidence and handle discrepancies with linked adjustment/reconciliation, not destructive rewriting.
- Reminders, retry and mandate execution remain under approved eligibility and authority. Uncertainty cannot authorize new execution.
- Gross payment and settlement are not identical: example gross INR 10,000 with gateway fee INR 200 and settlement INR 9,800 is not by itself a customer underpayment.

## 12. Decision 11.11 — Commercial revenue models and Provider Agreements

Use one common development-controlled Commercial Policy Engine with DB-configured supported policies and versioned Provider Agreements. No independent executable policy scripts or separate engines by model. Provider's own Subscription fee is independent of Customer commercial revenue/settlement.

| Model | Approved semantics |
|---|---|
| Commission | Compute eligible commission on net eligible sales after discount, excluding tax, with applicable agreed rate/bounds. Calculation, payable and confirmed settlement are separate; refunds, reversals and chargebacks create linked adjustments. |
| Wholesale 2A | Keep reference retail price and wholesale rule separate; agreement governs the actual applicable prices, discount/refund responsibility and resulting margin. |
| Wholesale 2B | Keep wholesale price and authorized markup separately governed; distinguish reference, wholesale and actual selling price. No duplicate commission or unsupported markup. |
| Direct Sales | No automatic commission or wholesale margin entitlement merely because a Provider exists. |

- Each eligible Provider Agreement has stable identity and version. Main Portal governs the default model for new Provider relationships, applicable bounds and explicitly supported product-specific exceptions. Select one eligible model per applicable invoice line; no overlapping double commission/margin.
- Provider cannot unilaterally change its own model, agreement limits or retrospective terms. Apply Main Portal limits and authorized narrower restrictions. Missing/conflicting eligible policy fails; disclose accepted terms and preserve immutable Product/Price/Agreement/Policy snapshots.
- Seller, issuer, collector, Merchant of Record, beneficiary and tax responsibility are separately established under eligible legal/business terms. Collection by Main Portal or Provider does not determine all other roles. Split collection is not an initial approved implementation requirement.
- Payment processing fees, refunds, discount burden, tax and settlement responsibility remain separately governed by accepted agreement. No authority expansion through commercial roles.
- Development/test values are not production terms. Illustrative development/test fixture values (not default production configuration): Commission 20%, discount cap 10%, Wholesale 2A 70% of reference, Wholesale 2B 100% of reference with 30% markup. Do not convert these into production policy; production legal, tax and accounting validation remains required.

## 13. Decision 11.12 — Double-entry Ledger, settlement, payout and recovery

### 13.1 Ledger

- Common immutable double-entry commercial ledger with independent commercial account/context and currency, stable journal/entry IDs and DB-backed account catalogue. Do not invent a consolidated cross-context balanced entry or double count independent Main Portal/Provider ledgers.
- Customer's own business accounting remains independent. Commercial allocation is not automatically statutory revenue recognition. Principal/agent treatment and legal responsibilities must be independently valid.
- Journal states: Draft (initial), Posted, Discarded. Draft is not posted. Posted and Discarded are final. Reject unbalanced entries; no edit/delete of Posted journals. Corrections are separately authorized, balanced, linked reversal or adjustment records; preserve original state and history.
- Development-controlled posting contract and supported DB mapping/templates; no arbitrary executable scripts. Distinguish actual event time from posting time; reports are authoritative and governed. Enforce authorization, audit, atomicity and idempotency.

### 13.2 Settlement and payout

- Distinguish actual commercial obligation, payout instruction, attempt and confirmed settlement. Commission payable/receivable or wholesale receivable/settlement is not automatically equivalent to a payout.
- Apply configurable eligible cycles, cutoff, minimum, holds and partial settlement where supported. One payout may settle multiple eligible obligations, and one obligation may be settled by multiple payouts, with exact context allocation and no double settlement.
- Payout lifecycle: Pending, Processing, Successful, Failed, Cancelled; see §16. Failed or cancelled attempt does not extinguish valid obligation. Uncertainty is not false success or failure; maintain appropriate reservations until authoritative outcome. No blind retry.
- Refund execution follows the same five-state execution matrix, independent of payout and underlying payment lifecycle. Approval is separate from confirmed external execution.
- Returned payout, refund, chargeback and recovery are distinct linked events. Govern approved negative recovery by supported carry-forward, receivable, repayment or write-off terms; no arbitrary bank debit. Preserve balanced linked history.
- Commercial credit supports eligible account allocation, refund or adjustment; it is not a general digital wallet.
- Production accounting templates, statutory recognition, legal/tax/banking rules and terms require separate verification; examples are not production approval.

### 13.3 Financial Period

Financial Period governance is specified in §15 (Decision 11.14-A). Financial Period Open/Closed is independent of invoice, journal, payment, payout and other lifecycles. Do not use period reopening to edit historical posted journals.

## 14. Decision 11.13 — Service Provider migration and commercial continuity

- Support eligible Main Portal → Provider, Provider → Provider and Provider → Main Portal migration with coordinated but independently governed structural and commercial cutover.
- Preserve Organization/Business Unit/User identities, data, business ownership and independent relationships. Do not infer ownership changes, Mapping transfers or hierarchy changes beyond separately authorized structural rules.
- Prefer contract-preserving continuation where eligible. Otherwise use authorized accepted amendment or replacement under explicit terms. No automatic cancellation, expiry, repricing, entitlement change or overlapping effective terms merely because Provider changes. Apply separately accepted future renewal terms.
- Source capacity release and target capacity acquisition are coordinated atomically. Actual Customer Business Unit, user, desktop, storage and trial history/usage do not reset. Recheck Add-on compatibility, responsibility and overallocation; resolve issues explicitly.
- The original Commercial Account is not automatically transferred; select/create an eligible target account under governed cutover. Preserve original debts and history unless a specific authorized resolution applies. Migration does not automatically extinguish or transfer old debts. Distinguish migration eligibility from independently applicable debt policy.
- Credit/advance transfer, refund or adjustment requires explicit eligible authorized linked handling. Old Provider's commissions, receivables and settlement obligations do not automatically become the new Provider's; authorized reallocation/recovery must preserve balanced records.
- End old Provider's current authority as applicable; preserve governed access to its own permitted historical records. New Provider does not gain old confidential information. No cross-context visibility through migration.
- Pending payment, refund, payout, settlement and reconciliation remain in original applicable context unless an approved explicit operation changes their responsibility. Revalidate scheduled operations and approvals, including Group 09 uncertainty.
- Provider suspension, expiry or closure does not automatically cancel Customer subscriptions. Main Portal-governed continuity is independent; do not infer assumption of debts or other obligations.
- Preview eligible migration, accepted terms, actual cutover time, revalidation, atomicity, idempotency, concurrency, failure handling and audit. Failed cutover preserves prior valid state and does not create overlapping authority/capacity.

## 15. Decisions 11.14 and 11.14-A — Integrated architecture and Financial Period governance

### 15.1 Integrated commercial architecture (11.14)

- All commercial functions share the supported DB-backed identities, product/price/policy/Agreement/Add-on/entitlement contracts. One effective base per eligible subject. Current catalogue eligibility is independent of existing contract validity.
- Renewal is a new logical instance with immutable accepted terms and lineage; old validity/grace ends as applicable at authorized cutover. Trial conversion and amendment retain their independently approved semantics.
- Order/Scheduled Change has a common independent lifecycle; approval, payment and external execution are independently governed. Catalogue Version, Journal, Payout, Refund and Financial Period lifecycles remain distinct.
- Overallocation, outstanding amount, partial refund, settlement, account credit and uncertain outcome are derived conditions, not extra invented States. Late payment follows actual authoritative event and reconciliation; never revive a terminal contract merely because payment arrives late.
- Maintain balanced exact-context financial records and auditable lineage, with current authorization and data protection on every applicable UI/API/job/alternate path. Apply Groups 01–10 independently. No commercial state, payment, ownership or mapping can expand an independent permission or clearance.
- Preserve historical accepted terms and immutable posted financial records. Backend enforcement, atomicity, concurrency safety, idempotency and authoritative external outcome validation are mandatory.
- Maintain separate DEV and production configuration and infrastructure monitoring. Documentary approval is not technical, code, runtime, production legal/accounting or coverage acceptance.

### 15.2 Supplemental 11.14-A — Financial Period initial state and governance

The following is a semantic consolidation of the twelve approved supplemental rules; original literal numbering is not asserted.

1. Financial Period initial State is Open.
2. Exactly two States: Open and Closed.
3. Exactly two allowed non-self transitions: Open → Closed and Closed → Open; neither State is terminal.
4. Eligible normal posting and authorized journal adjustment may occur only while the applicable Financial Period is Open, within exact authorized context, date, period and applicable posting requirements.
5. Closing requires current independent authorized authority and applicable validation, eligibility and approval; it must preserve period and journal integrity.
6. While Closed, normal posting and adjustment into that period are prohibited. Governed historical view/reporting remains independently authorized.
7. Reopening is an independent current-authority operation with recorded reason, audit and applicable approval. It is not a routine bypass of closure.
8. No edit or deletion of a Posted Journal is allowed in either State; reopening does not make a posted journal editable.
9. Late events use an authorized reopening or the applicable approved late-posting policy; do not silently post into a Closed period.
10. Financial Period lifecycle remains independent of Journal, Invoice, Payment, Refund, Payout, settlement and other commercial lifecycles.
11. Preserve applicable authorization, security, exact context, time and data integrity, immutable financial history and audit.
12. Apply atomicity, concurrency safety and invalid-operation enforcement to posting, closing and reopening; do not permit competing operations to bypass period status.

| Operation | Open | Closed |
|---|---|---|
| Governed view/report | Conditional on independent authorization | Conditional on independent authorization |
| Eligible posting/adjustment | Conditional on all applicable requirements | Prohibited |
| Edit/delete Posted Journal | Prohibited | Prohibited |
| Close | Authorized and validated | Not applicable as a transition |
| Reopen | Not applicable as a transition | Independent authorized reopening |

## 16. Lifecycle definitions and transition sets

Notation: each row lists only allowed non-self destinations; a dash denotes no outgoing transition. A transition is not a permission by itself. Apply every current applicable actor, eligibility, effective-time, business, authorization, approval, audit, atomicity and concurrency rule. Do not infer a forbidden transition from an unrelated lifecycle. Apply the defined State labels and counts; unresolved mandatory semantic or coverage gaps must be resolved before the affected package starts.

### 16.1 Catalogue product — 4 States, 6 transitions

| State | Allowed destination(s) |
|---|---|
| Draft | Active, Archived |
| Active | Inactive, Archived |
| Inactive | Active, Archived |
| Archived | — |

Initial Draft; Archived terminal. Publish eligible substantive terms through independent version governance.

### 16.2 Catalogue Version — 3 States, 2 transitions

| State | Allowed destination(s) |
|---|---|
| Draft | Published, Discarded |
| Published | — |
| Discarded | — |

Initial Draft; Published and Discarded terminal. Published material terms immutable.

### 16.3 Subscription — 7 States, 21 transitions

| State | Allowed destination(s) |
|---|---|
| Pending Activation | Trial, Active, Cancelled, Expired |
| Trial | Active, Grace Period, Suspended, Cancelled, Expired |
| Active | Grace Period, Suspended, Cancelled, Expired |
| Grace Period | Suspended, Cancelled, Expired |
| Suspended | Trial, Active, Grace Period, Cancelled, Expired |
| Cancelled | — |
| Expired | — |

Initial Pending Activation; terminal Cancelled/Expired. The Suspended → Trial/Active/Grace transition requires original eligible term/state and all restoration checks. Renewal of an eligible Grace term establishes a new term, not Grace → Active on that same instance.

### 16.4 Add-on — 5 States, 9 transitions

| State | Allowed destination(s) |
|---|---|
| Pending Activation | Active, Cancelled, Expired |
| Active | Suspended, Cancelled, Expired |
| Suspended | Active, Cancelled, Expired |
| Cancelled | — |
| Expired | — |

Initial Pending Activation; Cancelled and Expired terminal.

### 16.5 Order / Scheduled Change — 6 States, 6 transitions

| State | Allowed destination(s) |
|---|---|
| Draft | Pending, Cancelled |
| Pending | Completed, Cancelled, Expired, Failed |
| Completed | — |
| Cancelled | — |
| Expired | — |
| Failed | — |

Initial Draft; Completed, Cancelled, Expired, Failed terminal. Approval, payment and execution are independent; uncertain outcome follows 09.08-A, not an invented State.

### 16.6 Invoice — 7 States, 22 transitions

| State | Allowed destination(s) |
|---|---|
| Draft | Open, Void |
| Open | Partially Paid, Paid, Past Due, Void, Uncollectible |
| Partially Paid | Open, Paid, Past Due, Uncollectible |
| Paid | Open, Partially Paid, Past Due |
| Past Due | Open, Partially Paid, Paid, Void, Uncollectible |
| Void | — |
| Uncollectible | Open, Partially Paid, Past Due |

Initial Draft; Void terminal. Apply legal/financial eligibility and linked authorized allocation/reversal events. No Paid → Void or direct Uncollectible → Paid. Authorized reopen is required before applicable subsequent paid outcome. Past Due precedence applies under the approved rules.

### 16.7 Payment — 5 States, 6 transitions

| State | Allowed destination(s) |
|---|---|
| Initiated | Processing, Successful, Failed |
| Processing | Successful, Failed |
| Successful | Reversed/Refunded |
| Failed | — |
| Reversed/Refunded | — |

Initial Initiated. Reversed/Refunded denotes the full reversal/refund outcome; partial refund remains Successful. Uncertainty is not a state.

### 16.8 Journal — 3 States, 2 transitions

| State | Allowed destination(s) |
|---|---|
| Draft | Posted, Discarded |
| Posted | — |
| Discarded | — |

Initial Draft. Posted immutable; separately linked reversal/adjustment records.

### 16.9 Payout — 5 States, 6 transitions

| State | Allowed destination(s) |
|---|---|
| Pending | Processing, Successful, Failed, Cancelled |
| Processing | Successful, Failed |
| Successful | — |
| Failed | — |
| Cancelled | — |

Initial Pending. Independent obligations survive applicable unsuccessful attempts. Use authoritative evidence and no duplicate execution.

### 16.10 Refund execution — 5 States, 6 transitions

| State | Allowed destination(s) |
|---|---|
| Pending | Processing, Successful, Failed, Cancelled |
| Processing | Successful, Failed |
| Successful | — |
| Failed | — |
| Cancelled | — |

Initial Pending. Execution lifecycle is independent of original Payment state, approval and allocation. Preserve linked records and authoritative outcome.

### 16.11 Financial Period — 2 States, 2 transitions

| State | Allowed destination(s) |
|---|---|
| Open | Closed |
| Closed | Open |

Initial Open. Neither terminal. See §15.2 for approved operation matrix and preconditions.

### 16.12 Aggregate inventory

| Lifecycle | States | Non-self transitions |
|---|---:|---:|
| Catalogue product | 4 | 6 |
| Catalogue Version | 3 | 2 |
| Subscription | 7 | 21 |
| Add-on | 5 | 9 |
| Order / Scheduled Change | 6 | 6 |
| Invoice | 7 | 22 |
| Payment | 5 | 6 |
| Journal | 3 | 2 |
| Payout | 5 | 6 |
| Refund execution | 5 | 6 |
| Financial Period | 2 | 2 |
| **Total** | **52** | **88** |

## 17. Lifecycle verification contract — 176 checks

The approved 16-point lifecycle standard applies to each of the 11 lifecycles. Master §14.14-C is the authoritative state-operation allowlist and §14.14-D.1–D.6 defines each lifecycle's preconditions, causes and effects. Use these exact matrices together with §16; a destination listed in the state graph is not unconditional permission to execute. Enumerate each state/operation and each permitted and forbidden edge against its canonical Master conditions rather than create a second competing operation matrix. The resulting 176-check inventory is a requirement, not evidence of actual acceptance. Every lifecycle needs separately supported evidence for all applicable criteria. Mark justified not-applicable items explicitly, not as implicit PASS.

| ID | Check |
|---|---|
| LC01 | Complete State inventory |
| LC02 | State definitions |
| LC03 | Initial State and conditions |
| LC04 | Allowed operations |
| LC05 | Prohibited operations |
| LC06 | Complete transition matrix |
| LC07 | Transition preconditions |
| LC08 | Authorized actor/system cause |
| LC09 | Manual/automatic behavior |
| LC10 | Independent authorization |
| LC11 | Cross-concept effects |
| LC12 | Restoration semantics |
| LC13 | Terminal behavior |
| LC14 | Pending operations |
| LC15 | History and audit |
| LC16 | Atomicity, concurrency and invalid-transition handling |

## 18. Integrated acceptance scenarios (40)

These are reconstructed semantic scenario descriptions, not a verbatim original test corpus or executed tests. All scenarios require separate development/runtime acceptance.

| ID | Required observable behavior | Canonical clause references |
|---|---|---|
| G11-AC-01 | Exactly two eligible initial base Subscription Families; no third Family inferred. | §2 |
| G11-AC-02 | Shop cannot independently purchase a separate base Subscription. | §2–3 |
| G11-AC-03 | Distributor cannot independently purchase a separate base Subscription. | §2–3 |
| G11-AC-04 | Any supported Distributor/Shop mixture consumes one combined Business Unit capacity per eligible unit. | §2–3, §7.2 |
| G11-AC-05 | Eligible new same-Organization units receive Organization-wide coverage within current purchased capacity. | §3, §7.1–7.2 |
| G11-AC-06 | Mapping to an external Organization's Shop does not transmit commercial entitlement. | §3, §6, §19 |
| G11-AC-07 | Runtime module configuration cannot exceed development-defined supported applicability. | §5 |
| G11-AC-08 | New Module/Permission registration does not grant Roles/Permissions automatically. | §5; Group 06 |
| G11-AC-09 | Base and eligible Add-on entitlement compose according to the supported typed rule, without double count. | §6–7.1 |
| G11-AC-10 | Incompatible Add-on purchase/application is rejected. | §6 |
| G11-AC-11 | Suspended/Deactivated eligible objects retain applicable capacity consumption. | §7.2 |
| G11-AC-12 | Applicable final object state releases capacity only under approved counting rules. | §7.2 |
| G11-AC-13 | Retained persistent historical storage continues to count. | §4.2, §7.2 |
| G11-AC-14 | Concurrent consumption cannot exceed a hard limit or double allocate capacity. | §4.2, §7.2 |
| G11-AC-15 | Storage-limit enforcement does not delete data or disable unrelated authorized historical reading. | §4.2, §7.2 |
| G11-AC-16 | Controlled downgrade handles overallocation explicitly without unauthorized deletion, termination or charge. | §7.2, §10 |
| G11-AC-17 | Trial repeat cannot be gained by changing name, owner, admin, plan or Provider without approved eligibility. | §8 |
| G11-AC-18 | Trial-to-paid conversion preserves identity/data/usage and avoids overlapping effective terms. | §8, §9.1, §15.1 |
| G11-AC-19 | Trial extension and expiry enforce actual server-time and approved eligibility. | §8 |
| G11-AC-20 | Grace cutoff is effective even when a status worker has not yet run. | §9.1, §16.3 |
| G11-AC-21 | Suspension does not automatically extend a term or grace period. | §9.1 |
| G11-AC-22 | Restoration requires clearance of every independently applicable restriction. | §9.1, §16.3–16.4 |
| G11-AC-23 | Cancelled/Expired subscription instances are not revived. | §9.1, §16.3 |
| G11-AC-24 | Renewal/amendment preserves historical accepted terms and prevents overlapping effective base terms. | §9.1, §10, §15.1 |
| G11-AC-25 | Partial payment and outstanding invoice amounts remain accurately allocated and governed. | §11.1, §11.3, §16.6 |
| G11-AC-26 | Duplicate payment evidence or callbacks do not produce duplicate allocation/activation. | §11.2–11.3 |
| G11-AC-27 | An uncertain external outcome does not authorize blind retry, duplicate submission or false success/failure. | §11.2–11.3, §13.2, §15.1 |
| G11-AC-28 | Commission, Wholesale 2A, Wholesale 2B and Direct Sales resolve under eligible versioned terms with distinct semantics. | §12 |
| G11-AC-29 | Journal posting rejects unbalanced entries and respects exact commercial context. | §13.1, §15.2 |
| G11-AC-30 | Posted journal cannot be edited/deleted; use authorized linked balanced adjustment/reversal. | §13.1, §15.2, §16.8 |
| G11-AC-31 | Refund and commission adjustment preserve linked history and independent obligations. | §11.3, §12–13 |
| G11-AC-32 | Concurrent settlement cannot allocate or pay the same obligation twice. | §13.2, §16.9 |
| G11-AC-33 | Service Provider migration preserves eligible business/account/data identities. | §14 |
| G11-AC-34 | Source/target capacity transfer is coordinated atomically and failure preserves prior valid allocation. | §14 |
| G11-AC-35 | Historical financial obligations remain in the original applicable context absent explicit authorized resolution. | §14 |
| G11-AC-36 | Old Provider loses ineligible current access; new Provider does not acquire old confidential records. | §14; Group 15 |
| G11-AC-37 | Provider expiry/suspension/closure does not automatically cancel eligible Customer contracts. | §14 |
| G11-AC-38 | Entitlement/payment cannot grant Permission, Scope, Clearance or override Deny/Approval. | §5, §7.1, §19 |
| G11-AC-39 | Equivalent backend enforcement applies to all applicable clients, APIs, jobs and alternate paths. | §7.2, §15.1, §19 |
| G11-AC-40 | Integrated E2E/security verification and separate backend/frontend coverage acceptance are required; concept approval is not runtime acceptance. | §17, §19; Group 14 |

### 18.1 Existing commercial contract coverage and Roadmap allocation

Scenario references above identify current canonical clauses; the forty integrated scenarios are not an exhaustive replacement for the independently mandatory lifecycle and operation checks. Apply the following allocation to the complete existing clauses, including aspects not captured by a single integrated scenario. These are verification boundaries derived from current approved requirements, not additional commercial policies or newly approved numbered scenarios.

| Canonical source | Required verification boundary | Package |
|---|---|---|
| §§2–3 (11.01–11.02) | Exact commercial subject, purchaser/payer/beneficiary distinctions; two families, combined eligible units and current independent coverage; no third base family or unrelated entitlement. | GF-07A–B, GF-08B–C |
| §4 (11.03) | Product/price/policy/version identities; exact accepted immutable terms, new-sale versus renewal eligibility, restricted catalogue writes, prospective changes, no destructive historical edits; independent attributable logical database/file storage, reservations and exclusions. | GF-07A–B, GF-07E |
| §§5–7 (11.04–11.06) | All registered applicability and independent availability/entitlement controls, four add-on types, supported typed composition, incompatible and duplicate grants, exact counting for units/users/devices/storage, hard-limit and concurrent enforcement. | GF-07A–B, GF-07E, GF-08C, GF-09D |
| §§8–10 (11.07–11.09) | Trial eligibility and actual cutoff; independent subscription/add-on state, restoration and validity; accepted renewal, amendment, upgrade/downgrade, cancellation timing, proration and incompatible add-on handling; no overlapping terms or inferred deletion. | GF-07B, GF-07E, GF-08B–C |
| §11 (11.10) | Exact issuer/currency/tax context, independent order/invoice/payment/allocations, all invoice state guards and truthful evidence; verified payment is not activation; zero-payable, partial, excess, refund/reversal and uncertain outcomes without duplicate effects. | GF-07C–D, GF-07E |
| §12 (11.11) | Four distinct models, exact invoice-line applicable agreement/version and accepted commercial terms; seller/issuer/collector/beneficiary responsibilities and no overlapping commission/margin; no test-fixture values as live terms. | GF-07B, GF-07D |
| §§13,15.2 (11.12,11.14-A) | Balanced context-specific immutable ledger, eligible settlement allocation and payout/refund attempts, independent obligations and adjustments; every Financial Period operation and both transitions, concurrent posting/closing/reopening and no historical journal mutation. | GF-07C–D |
| §14 (11.13) | Exact migration authority, independently accepted terms, atomic source/target capacity, historical obligations, current access fencing, no provider-related automatic cancellation or transfer. | GF-10B, GF-11A–B |
| §§15–19 (11.14 and integrated acceptance) | All eleven lifecycle matrices, 52 states, 88 allowed transitions and 176 lifecycle verification points; all forbidden edges, actual actor and operation-state combinations, independent authority, commercial and data-protection gates; current evidence and independent verification. | GF-07A–F, GF-08B–E, GF-10B–C, GF-11A–B |

For documentary allocation of all 176 lifecycle requirements, use the definition order in §16.12 as G11-L01–G11-L11 and the LC01–LC16 suffix in §17 (for example G11-L01.LC01). Bind each to the authoritative Master §14.14-B–D matrix, exact permitted/forbidden operation, actor, preconditions, effects and independent guards. The forty integrated scenario IDs remain unchanged. Exact actual operation and test/evidence bindings remain mandatory at authorized delivery. Apply Group 12 for commercial communications, Group 13 for financial evidence/retention and Group 15 for support entitlements. No new pricing, legal/accounting interpretation, live financial execution or development is authorized.

## 19. Cross-group and development acceptance boundaries

- Apply account contexts and credential/session/device rules independently (Groups 03–05); successful payment or a base Subscription cannot authenticate a user or replace a protected administrator.
- Ownership remains informational (Group 02), Mapping remains an independent relationship (Group 01), and neither supplies commercial coverage or migration eligibility. Group 01.02-A independently governs business closure; financial obligations remain governed by their applicable rules.
- Group 06 development catalogue and role rules, Group 07 scope/delegation, Group 08 Deny/record binding, Group 09 approval/uncertain outcomes, and Group 10 field protection all remain independent. Never convert commercial eligibility into operational access.
- Maintain applicable backend/frontend verification and security/coverage acceptance separately. The applicable coverage thresholds are defined in [Group 14, Decision 14.10](14-Development-Standards-and-Final-Acceptance.md#decision-1410--comprehensive-testing-verification-quality-assurance-and-acceptance): at least 90% application-wide backend line coverage and at least 90% independently for frontend lines, statements, functions and branches; all applicable integrated E2E, runtime, concurrency, financial and protected security checks remain unverified in this reconstruction.

### Secure error disclosure — applicable common contract

Plan, capacity, module, payment, invoice, ledger, reconciliation and migration failures shall not reveal another context’s plan, capacity, commercial figures, transaction existence, payment/provider reference or protected eligibility rules. An authorized customer may receive a practical explanation of its own permitted plan limits. Preserve commercial ledger integrity, actual outcome and independent authorization; technical failures shall not imply confirmed payment or safe retry. Apply [Group 14 — Secure Error Disclosure Contract](14-Development-Standards-and-Final-Acceptance.md#secure-error-disclosure-contract) and [Group 10 — error disclosure boundary](10-Sensitive-Data-Classification-and-Protection.md#error-disclosure-boundary). Verification is included in the applicable operation acceptance evidence; no new lifecycle, permission or business rule is created.


### Backend architecture integration

Commercial owns subscription, plans, entitlement, capacity and ledger responsibilities. Entitlement remains separate from central authorization. Govern capacity and ledger mutations through authoritative contracts and transaction-specific integrity/reconciliation, not direct cross-module writes. Register approved capabilities through controlled definitions and keep runtime assignments/settings independent. No approved commercial rule or ledger semantic is changed. Apply [Group 14 — Approved Backend Architecture Contract](14-Development-Standards-and-Final-Acceptance.md#approved-backend-architecture-contract) (including applicable BA.R and BA.S references). This is an implementation boundary, not a new business rule, lifecycle or permission.


---
**Implementation entry requirement:** Apply all current Master §14 and Group 11 requirements, complete actor/operation and scenario traceability, and resolve any missing mandatory rule or acceptance case before the affected package starts. Complete all applicable mandatory rule and scenario mappings before implementation; documentary requirements are not runtime acceptance.

### Domain and White Label integration

Domain and branding are independent supported Boolean Feature entitlements. `domain.custom` applies only to the owning Sub-Portal or Organization. Eligible Shop presentation under the Organization's `branding.custom` does not establish a separate Shop subscription; Distributor/Shop hostnames remain unsupported. Current Central Effective Entitlement Resolver, Product/Price and lifecycle rules govern both features. No implicit plan entitlement, price, charge or accepted-contract change. See [Domain and White Label Governance, §3](../Master/CBMS-Domain-and-White-Label-Governance.md#3-registry-configuration-and-entitlement-governance).

## Support integration

Group 15 Basic Support is a core capability with exact restricted purposes by account/entity/subscription state; this does not restore normal business eligibility. Premium support only through registered feature/service entitlements and accepted terms in the existing two families; no independent child subscription, automatic fee, compensation or implicit premium grant. Apply the canonical [Group 15 Support contract](../Group-15/15-Support-Service-Desk-and-Ticket-Management.md).

## Session management integration

Own-session management is a core account-security capability, not a paid feature or add-on. Concurrent user session limits are independent of Desktop Activation capacity, mobile activation, commercial user counts and entitlements. Ineligible accounts/contexts cannot obtain normal access through security management. Apply [Group 04 — Central Session and Token Management](04-Authentication-and-Security.md#8-decision-0408--central-session-and-token-management-0408-a).

Apply [Master §15.15 SPI.R010–R011](../Master/CBM_MASTER_BUSINESS_AND_ARCHITECTURE_DECISIONS..md#1515-sub-portal-initialization-and-operational-configuration-governance-approved) and [§13.11](../Master/CBM_MASTER_BUSINESS_AND_ARCHITECTURE_DECISIONS..md#1311-sub-portal-independent-operational-lifecycle-approved) to independent Provider readiness, actual applicable initial User and Customer capacity and accepted commercial terms. No new entitlement, free allowance or universal paid-active creation requirement; Provider operational state does not cancel independent Customer subscriptions. Preserve §14.10-A migration and financial continuity.

Apply [Master §15.16](../Master/CBM_MASTER_BUSINESS_AND_ARCHITECTURE_DECISIONS..md#1516-organization-initialization-and-operational-configuration-governance-approved) OIP.R012–R015,R019 to independent Organization creation/account/commercial activation, applicable initial User and combined Business Unit capacity, actual eligible current/future unit coverage and independently governed module readiness. No separate unit subscription, forced per-type split, free allocation or universal paid-active creation prerequisite.

Apply [Master §15.17](../Master/CBM_MASTER_BUSINESS_AND_ARCHITECTURE_DECISIONS..md#1517-business-unit-initialization-and-operational-configuration-governance-approved) BUI.R016–R017,R021 to existing combined Business Unit capacity, independent User allocation, Organization coverage and module readiness. No extra allocation on account reuse or Mapping, no separate unit subscription.
