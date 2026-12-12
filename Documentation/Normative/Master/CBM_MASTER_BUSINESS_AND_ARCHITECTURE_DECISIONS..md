# Centralized Business Management System (CBMS)
# Master Business & Architecture Decisions

| Document attribute | Value |
|---|---|
| Document status | Approved baseline of finalized decisions |
| Product status | Greenfield Foundation — pre-development readiness |
| Document role | Single authoritative source for finalized business and architectural decisions captured to date |
| Project stage | Business concept and logical architecture definition |
| Implementation authorization | This document does not authorize software implementation or deployment |
| Language | English |

## Contents

1. [Purpose, authority, and use](#1-purpose-authority-and-use-of-this-document)
2. [Project vision and product scope](#2-project-vision-and-product-scope)
3. [Canonical terminology and definitions](#3-canonical-terminology-and-definitions)
4. [How the relationship model must be read](#3a-how-the-cbms-relationship-model-must-be-read)
5. [Stable Core principles](#4-stable-core-principles)
6. [Business entity and ownership model](#5-business-entity-and-ownership-model)
7. [Service-provider architecture](#6-service-provider-architecture) — [Domain and White Label governance (§6.6)](#66-domain-name-and-entity-specific-white-label-governance)
8. [Platform-wide Services Architecture](#6a-platform-wide-services-architecture)
9. [Global Business Settings](#6b-global-business-settings)
10. [Accounting Management](#6c-accounting-management)
11. [Business Module Boundaries, Shared Models, and Connectivity Architecture](#6d-business-module-boundaries-shared-models-and-connectivity-architecture)
12. [Inventory Management and Warehouse Management Boundaries](#6e-inventory-management-and-warehouse-management-boundaries)
13. [Product/Item Management, Product Identity, Variants, Identifiers, and Trade Packaging](#6f-productitem-management-product-identity-variants-identifiers-and-trade-packaging)
14. [Pricing, Price References, Price Determination, and Price History](#6g-pricing-price-references-price-determination-and-price-history)
15. [HSN/SAC Classification, GST Rate Applicability, and Tax Determination](#6h-hsnsac-classification-gst-rate-applicability-and-tax-determination)
16. [Business Authority Scope](#7-business-authority-scope)
17. [Delegated Authority](#8-delegated-authority)
18. [Users, Roles, and Permissions](#9-users-roles-permissions-and-action-authorization)
19. [Configuration governance](#10-configuration-governance-defaults-inheritance-and-overrides)
20. [Approval Workflow governance](#11-approval-workflow-governance)
21. [Distributor–Shop relationships and mapping](#12-distributorshop-business-relationships-and-mapping)
22. [Business Entity Lifecycle and State Management](#13-business-entity-lifecycle-and-state-management)
23. [Subscription, Plans, Entitlements, and Billing](#14-subscription-plans-entitlements-and-billing)
24. [User Account Lifecycle and Initial Credential Establishment](#15-user-account-lifecycle-and-initial-credential-establishment)
25. [Sub-Portal migration and service continuity](#16-sub-portal-migration-and-service-continuity)
26. [Data archival and object-storage principles](#17-data-archival-and-object-storage-principles)
27. [Domain History and Audit Trail Management](#17a-domain-history-and-audit-trail-management)
28. [Stable Core, Configurable, Customizable, and Extensible principles](#18-stable-core-configurable-customizable-and-extensible-design-principles)
29. [Cross-concept invariants](#19-required-cross-concept-invariants)
30. [Illustrative scenarios](#20-illustrative-scenarios)
31. [Documentation governance](#21-documentation-governance)
32. [Technical and statutory references](#22-technical-and-statutory-references)
---

## 1. Purpose, authority, and use of this document

### 1.1 Purpose

This document defines the current approved project vision, business rules and logical architecture. It is the authoritative Master reference, specialized by the applicable current normative contracts in the Documentation Index.

The document exists to prevent finalized decisions from being lost, contradicted, interpreted inconsistently, or omitted when later architecture and development documents are prepared.

### 1.2 Single source of truth

This document is the single authoritative source for the finalized concepts and rules recorded in it. A later document may explain or specialize a rule for a particular domain, but it must not contradict or silently redefine this baseline.

When a later discussion explicitly changes an approved decision:

1. The change must be clearly approved by the project owner.
2. This master document must be updated to reflect the new decision.
3. Any dependent documentation must then be reviewed and updated consistently.
4. Maintain only current final decisions in project documentation. Do not create or retain separate chronological project-decision history or obsolete alternatives. Required business Domain History, Audit Trail and current verification evidence remain independently governed.

### 1.3 Final-decision-only rule

Only explicitly finalized and approved decisions belong in this document. Unresolved questions, pending choices, unapproved proposals, rejected approaches, and discussion history are not part of the authoritative decision record.

The absence of a topic from this document must not be interpreted as approval of an implementation or technical design for that topic.

### 1.4 Interpretation rules

- Definitions in Section 3 govern the meaning of capitalized CBMS domain terms used throughout this document.
- “Must” and “must not” express mandatory rules.
- “May” expresses an allowed capability, subject to all applicable higher-level rules and permissions.
- “For example” introduces an illustration, not an exhaustive list.
- Business ownership, business authority scope, user permission, service-provider responsibility, and business relationships are separate concepts. One must never be inferred automatically from another.
- No implementation detail, database structure, framework, programming language, or infrastructure choice is implied unless expressly stated.

---

## 2. Project vision and product scope

### 2.1 Project identity

The officially approved product name is **Centralized Business Management System (CBMS)**. The official product domain is **`cbmsys.in`**.

Earlier references to **CBMS**, **CBMS Portal**, or **Central Business Management (CBMS) Portal** in existing architecture terminology are legacy product-name references; they do not establish a separate product or override this finalized name. Established architecture terms such as Main Portal and Sub-Portal retain their existing meanings. This identity decision does not by itself assert DNS configuration, hosting, certificate issuance, or deployment readiness.

The official product domain is distinct from eligible externally controlled Custom Hostnames. Platform hostname governance, optional custom-domain capability, canonical entry, and entity-specific White Label presentation are governed by §6.6. No identity statement establishes live DNS, certificate, hosting or implementation readiness.

CBMS is a comprehensive SaaS-based business-management platform combined with a white-label service-provider ecosystem.

### 2.2 Product objective

CBMS is intended to provide practical, user-friendly business-management services to different types of businesses while supporting independent service providers, strong business boundaries, centralized platform governance, and long-term expansion.

CBMS's product objective is to provide a unified portal ecosystem through which an eligible business can access the broad set of business capabilities it needs in one coherent environment. This unified experience must be achieved by composing independently bounded Business Modules, Shared Domain Models, and Internal Platform Capabilities—not by merging domain responsibilities, creating duplicate sources of truth, or weakening ownership and isolation. The capabilities presented to each business must be governed by explicit applicability, Service/Subscription entitlements where relevant, authority, User Scope, Permissions, and configuration. The product must be extensible to new business needs without assuming that every capability is mandatory or applicable to every business.

### 2.3 Initial business-management capabilities

The product vision includes:

- Accounting Management.
- Product/Item Management.
- Inventory Management.
- Warehouse Management.
- Human Resource Management.
- Reports and Analytics.
- Point of Sale (POS).
- Additional practical business-management capabilities introduced in the future under Main Portal governance.

These are initial product capability areas, not a declaration that every named capability is automatically an independent Business Module. The distinction between Business Modules, Shared Domain Models, Internal Platform Capabilities, Application Client Channels, and External Connectivity Capabilities is governed by Sections 6D and 6E. Reports and Analytics infrastructure is shared, while the business meaning and authoritative calculations of each domain's reports remain with that domain.

### 2.4 Explicit current-scope exclusions

The current project vision excludes:

- E-commerce.
- Service Centre Management.
- Warranty Management.

The independent Service Centre Management business module exclusion does not exclude the Group 15 Foundation support and ticketing capability. These exclusions describe the current approved product vision. They are not an implementation decision about how any future scope change must be delivered.

### 2.5 Design qualities

The CBMS architecture must support:

- Scalability.
- Configurability.
- Extensibility.
- Customization.
- Explicit applicability across different business types, business contexts, and operating conditions.
- Controlled override capability, subject to explicit authority and immutable system boundaries.
- Strong business-ownership boundaries.
- Strict business and tenant isolation.
- Centralized governance.
- Data integrity.
- Security.
- User-friendliness.
- Long-term maintainability.

### 2.6 Architecture-wide design doctrine

Every business concept, capability, module, workflow, integration, configuration model, and technical design must be evaluated deliberately against the following dimensions:

1. **Scalability:** Can the capability support growth in businesses, users, records, transactions, workload, and service-provider participation without fundamental redesign?
2. **Configurability:** Can legitimate differences in business policy and operation be expressed through governed settings rather than unnecessary code forks?
3. **Extensibility:** Can new capabilities, business types, workflows, integrations, and rules be added through clear boundaries and contracts?
4. **Customization:** Can a business adapt permitted behaviour, presentation, workflows, and operational choices to its own legitimate needs without changing another business's context?
5. **Override capability:** Can an authorized level override an inherited default or policy where explicitly permitted, while remaining within higher-level authority and immutable system limits?
6. **Applicability:** Can a feature, rule, configuration, workflow, or policy be applied to the correct business types, entities, users, roles, actions, locations, and circumstances—without unintentionally affecting contexts for which it is not intended?
7. **Business-specific variation:** Can different businesses use different permitted settings and workflows within the same CBMS platform, without requiring separate product forks?
8. **Maintainability and operability:** Can these variations be understood, audited, tested, supported, and evolved without uncontrolled complexity?

These dimensions are design obligations, not a requirement to make every feature configurable. For each capability, the architecture must deliberately decide what is invariant, what is configurable, what is customizable, what may be overridden, and where it applies. A capability may remain fixed when variation would create security, integrity, consistency, or disproportionate complexity risks.

#### 2.6.1 Immutable boundary takes precedence

Business Data Isolation and Business Structure Hierarchy and Structural Integrity are strict Stable Core constraints. They must not be weakened, bypassed, or made subject to business-level customization, configuration, delegation, or override. All flexibility elsewhere must operate within these constraints, as well as Main Portal's supreme governance and other Stable Core rules.

An explicitly authorized business interaction does not merge the parties' data boundaries. It permits only the specific access or transaction allowed by the applicable relationship, authority, and permission rules.

#### 2.6.2 One platform, many legitimate business needs

CBMS must be capable of supporting materially different business requirements through governed applicability, configuration, customization, and extension wherever appropriate. Differences between businesses must not automatically require separate product versions or code forks.

This flexibility must be designed intentionally and independently at the relevant business scope. A setting or customization for one business must not silently affect another business. Higher-level governance may establish mandatory defaults, limits, and policies; lower-level variation is permitted only where expressly authorized.

#### 2.6.3 No flexibility by implication

The existence of a configuration facility, extension point, customization mechanism, or override capability does not grant permission to use it. Every variation remains subject to applicable authority scope, explicit permission, approval requirements where configured, system-defined bounds, auditability, and Stable Core constraints.

#### 2.6.4 Separate domain responsibilities; compose through explicit relationships

A real-world business subject may have many different aspects, attributes, records, rules, and lifecycle events. CBMS must not place all information concerning that subject into one oversized record, one universal master, or one Business Module merely because the information refers to the same Product, Service, Employee, Customer, Supplier, Asset, Transaction, or other subject.

Where aspects have different business purposes, authoritative owners, lifecycles, applicability, permissions, sensitivity, validation, history, or change frequency, they must be represented and managed by the appropriate separate domain model or responsible capability. Their relationship to the common subject must be established through explicit, typed, governed references and contracts. The common subject identity may serve as the stable reference point; it does not absorb ownership of every related fact.

For example, a Product Variant may be the common subject referenced by Product/Item attributes and specifications, Product-declared price records, Sales-owned selling-price records, Purchase-owned supplier-price records, Inventory-owned cost/valuation records, HSN/SAC classification assignments, and GST Rate Applicability Rules. Those records are related to the same Variant but remain independently owned and governed according to their business meaning. A consumer workflow may assemble the relevant views and calculations without merging their authoritative models.

This rule is not an instruction to create a separate Module or model for every individual field. Cohesive facts that share the same business responsibility, lifecycle, authority, and validation may remain together. Separation is required when it preserves meaningful domain ownership, independent configuration, customization, applicability, security, history, or evolution. Excessive fragmentation, duplicated sources of truth, circular dependencies, and untyped references are also prohibited.

A composed screen, report, workflow, calculation, or transaction may consume several domain models through explicit contracts. It must preserve each source owner's authority, version, provenance, permissions, correction lifecycle, and data-isolation boundary. A reference, association, or calculated result does not transfer ownership or create shared-write authority.

---

## 3. Canonical terminology and definitions

This section defines terms that must be used consistently. Similar-sounding terms are not interchangeable.

### 3.1 CBMS Ecosystem

The **CBMS Ecosystem** is the complete platform environment governed by Main Portal. It includes Main Portal, Sub-Portals, customer Organizations/Tenants, Distributors, Shops, their users, their permitted business relationships, and the services and data managed within CBMS.

### 3.2 Main Portal

**Main Portal** is the central and permanently supreme platform authority and the primary SaaS service provider of the CBMS Ecosystem. It governs the platform, establishes mandatory ecosystem rules, determines and controls subordinate authority, and may provide software services directly to customer businesses.

Main Portal is not merely another Sub-Portal. Its supreme authority is a permanent Stable Core principle.

### 3.3 Sub-Portal

A **Sub-Portal** is an independently owned and operated SaaS service-provider business operating within the CBMS Ecosystem under authority delegated by Main Portal. It may have its own owner, service-provider identity, branding, and permitted customer operations.

A Sub-Portal is a service provider. It is not a Tenant and is not a customer Organization. It has no authority over another Sub-Portal and cannot establish or enlarge its own platform authority.

### 3.4 Service Provider

A **Service Provider** is the platform business that makes CBMS software services available to a customer business. For a given customer service context, the provider is Main Portal directly or an authorized Sub-Portal.

Being a Service Provider does not make that provider the owner of the customer business, its data, or its assets. Service provision, business ownership, and platform authority are separate relationships.

### 3.5 Organization

An **Organization** is an independent customer business that uses CBMS software services. It has its own Business Identity, ownership, business data, internal business structure, and associated users. It may receive services directly from Main Portal or through an authorized Sub-Portal.

An Organization may have multiple direct structural children of either or both permitted types: Distributor and Shop. Multiple Distributors may be grouped as a **Distribution Network**; multiple Shops may be grouped as a **Retail Network**. An Organization with both distribution and retail operations has a **Hybrid Network** configuration. These are operating configurations/groupings, not separate Business Identities, Owners, Service Providers, or customer businesses. Each Distributor and Shop retains its own Business Identity, independent Owner ID Set, and separately recorded Ownership Links and Ownership IDs. Structural membership does not determine or automatically inherit Ownership.

### 3.6 Tenant

A **Tenant** is the logical customer-service and isolation context within CBMS for an Organization's use of the platform. Tenant is a service/data-boundary concept; it is not a Service Provider, Owner, User, or Business Relationship.

For the initial business model, an Organization has one primary Tenant context. The Organization's business identity and the Tenant's logical isolation purpose remain conceptually distinct even when associated one-to-one.

### 3.7 Business Identity

A **Business Identity** is the complete CBMS identity representation of a business or identifiable business-operating context. It comprises two distinct identity dimensions: **Legal Identity** and **Professional Identity**. These dimensions serve different purposes and must not be treated as interchangeable. A Business Identity is distinct from its Owner, Users, Service Provider, Tenant context, Business Structure, and Business Relationships.

A **Legal Identity** represents the person or legal entity to which the relevant business activity legally belongs. It is represented using applicable legal particulars and identifiers, which may include legal name, legal form, incorporation/registration identifiers, PAN or other taxpayer identifier, applicable GST Taxpayer Profile and GST Registrations, registered address, and relevant statutory particulars. Legal Identity is not synonymous with a GSTIN: GSTIN identifies a particular GST Registration, and one legal taxpayer may have multiple registrations where applicable law permits or requires.

A **Professional Identity** represents how a business, service, location, branch, Shop, or other identifiable operating context presents and is recognized in actual commercial/professional activity. It may include its trading/business name, brand, branch/Shop name, business category, operating address/location, contact details, logo/branding, and other context-specific particulars. It may be independently maintained even when the relevant Legal Identity is shared with other Professional Identities.

Legal Identity and Professional Identity are separate but related. One Legal Identity may be associated with multiple distinct Professional Identities. For example, five Shops may each have their own Shop name, location, contact details, and Professional Identity while operating under one legal taxpayer and one applicable GST Registration. The shared legal/tax identity does not merge the Shops' distinct Professional Identities or operational records. Conversely, a Professional Identity must not be assumed to have a particular Legal Identity or GST Registration without an explicit, verified association.

This two-dimensional identity model applies to all eligible CBMS identity-bearing contexts, not only customer businesses. Main Portal and each Sub-Portal may each maintain their own Legal Identity and Professional Identity for their respective platform/service-provider business. Organizations, Distributors, and Shops may each maintain the applicable Legal Identity and Professional Identity dimensions. A Shop's own Legal Identity is optional; its Professional Identity is required.

A Business Identity must not be replaced merely because the business changes its Service Provider or enters or leaves a Business Relationship. Changes to Legal Identity particulars or Professional Identity particulars must be handled as changes to the relevant identity dimension, with appropriate domain history and audit records; they must not silently merge distinct identities. Closed identity records must not be recycled for a different business or operating context.

#### 3.7.1 Identity dimensions and cardinality

1. One Legal Identity may be associated with multiple distinct Professional Identities, including multiple branches, Shops, or operating contexts.
2. A distinct Professional Identity does not automatically imply a distinct Legal Identity, legal person, GST Taxpayer Profile, GST Registration, Owner ID, or Ownership Link.
3. Shared Legal Identity does not merge distinct Professional Identities, operational records, locations, transactions, inventory, staff scopes, or business relationships.
4. The association between a Legal Identity and a Professional Identity must be explicit, validated, and effective-dated where appropriate. It must not be inferred solely from a shared Owner ID, similar name, common address, Business Structure, or Mapping.
5. The same two-dimensional model applies to Main Portal and Sub-Portals as service-provider businesses, and to customer/business entities and eligible operational contexts. A portal's Service Provider role does not remove the need to represent its own legal and professional identity.
6. Identity particulars must be maintained in the correct dimension. Legal names and statutory identifiers belong to Legal Identity; trading names, brand/branch/Shop presentation and operating contact/location particulars belong to Professional Identity, while shared or context-specific fields must be modelled without duplicating or conflating the two dimensions.

### 3.8 Owner / Ownership Holder

An **Owner** or **Ownership Holder** is an independent Owner Master record representing an individual person or legally eligible entity that owns a Business Identity. An Owner is not a User account. Every ownership-eligible Business Entity has its own independent Owner ID Set which may be unrecorded until established by authorized Main Portal registry operations (§5.3). One Owner may have independent Ownership Links with multiple businesses, and identical names do not establish identical Owner identity.

#### 3.8.1 Owner ID

**Owner ID** is the unique, immutable, system-generated CBMS identifier for one Owner Master record. It identifies the Owner independently of any Business Identity, Ownership Link, or User account. One Owner ID may be linked to multiple independent Business Identities. Owner ID is not a login credential or User ID. Owner Type and official name are required; additional legal identity details are recorded only where necessary and applicable. CBMS does not impose universal PAN, CIN, GSTIN, KYC, or unrelated personal-information collection.

#### 3.8.2 Ownership ID

**Ownership ID** is the unique identifier of one specific Ownership Link between an Owner ID and a Business Identity. Each distinct Owner-to-Business ownership relationship has its own Ownership ID. A Business Identity may have multiple Ownership IDs, and one Owner ID may participate in multiple Ownership Links across different businesses.

Ownership ID identifies the relationship only. It does not represent an equity percentage, financial share, investment amount, or economic interest. CBMS's ownership model records who owns or holds ownership rights in a business for informational registry purposes; it does not determine authority or calculate financial ownership.

#### 3.8.3 Ownership Link

An **Ownership Link** is the explicit relationship connecting an Owner ID to one Business Identity, identified by an Ownership ID. Ownership Links are independent of Business Structure, Service Provider Relationships, Business Relationships, User Accounts, and authorization. A Shop's Mapping to a Distributor does not create or change an Ownership Link. Ownership Links do not establish authority-scope eligibility and do not grant operational access or action Permissions.

### 3.9 Distributor

A **Distributor** is an identifiable distribution business entity whose direct structural parent is an Organization. An Organization may have multiple Distributor entities. A Distributor is a terminal structural entity under the currently approved Business Structure model: it cannot have a Shop, another Distributor, or any other business entity as a structural child. A Distributor must not exist as a standalone structural entity outside an Organization's Business Structure.

A Distributor must have exactly one direct Parent Organization as part of its Business Structure. That Parent Organization is mandatory when the Distributor is created; a Distributor must not be created as unassigned, standalone, or with multiple structural parents. The Distributor has its own independent Owner ID Set and explicit Ownership Links when recorded under §5.3; its structural Parent does not determine or automatically inherit Ownership. The Parent Organization relationship establishes structural membership only and does not determine Legal Identity, Professional Identity, Ownership, or the Distributor's Business Relationships. A Distributor must have a Professional Identity. Its own Legal Identity is optional and must be explicitly established and validated where applicable; it is not automatically inherited from its Organization or another entity.

### 3.10 Shop

A **Shop** is the unified CBMS retail business entity. The previous two-category classification of Shops has been discontinued. CBMS must not model Shops as separate entity types or separate Business Structure classifications based on ownership.

A Shop must have exactly one direct Parent Organization as part of its Business Structure. That Parent Organization is mandatory when the Shop is created; a Shop must not be created as unassigned, standalone, or with multiple structural parents. The Shop has its own independent Owner ID Set and explicit Ownership Links when recorded under §5.3; its structural Parent does not determine or automatically inherit Ownership. The Parent Organization relationship establishes structural membership only and does not determine Legal Identity, Professional Identity, Ownership, or the Shop's Business Relationships. A Shop is a terminal structural entity under the currently approved Business Structure model: it cannot have another Shop, a Distributor, or any other business entity as a structural child. An Organization may have multiple Shops and may have both Shops and Distributors at the same time.

Every Shop must have its own Professional Identity. Its own Legal Identity is optional and must be explicitly established and validated where applicable. A Shop may have its own Legal Identity or may be associated with another eligible Legal Identity, subject to verified legal facts and applicable law. A Shop's Legal Identity may differ where legally appropriate, and its Owner ID Set remains independent of its Parent Organization's Owner ID Set.

The Shop entity remains the same regardless of its ownership arrangement, Legal Identity, Professional Identity, or Business Relationships. Those are separate dimensions and must not create separate Shop structural classifications.

### 3.11 Business Structure

**Business Structure** means the permitted structural placement and direct Parent–Child relationships among CBMS's structural entities. The currently approved structure is Main Portal → Sub-Portal for Platform Structure, and Organization → Distributor / Shop for Customer Business Structure. Distributor and Shop are terminal structural entities. Service Provider relationships, Ownership Links, Business Identity associations, Business Relationships/Mapping, Authority Scope, User Scope Mapping, Roles, and Permissions are separate models and must not be inferred from structural placement.

### 3.12 Customer Business Ownership Independence

**Customer Business Ownership Independence** means that an Organization, Distributor, and Shop each have an independent Owner ID Set and explicit Ownership Links when recorded. Identical, partially overlapping, and entirely different Owner ID Sets are valid. Structural membership does not determine, inherit, cascade, or validate Ownership. An unrecorded Owner Set is permitted; when established, the registry records at least one valid Owner under §5.3. Missing registry information is not an operational eligibility condition.

This rule applies only to the Customer Business Architecture. Main Portal and Sub-Portal remain separate Service Provider businesses and may have different ownership from one another and from customer Organizations. Service Provider ownership is not inherited from, and does not impose ownership on, a customer business.

### 3.13 Business Relationship

A **Business Relationship** is an explicitly established association between distinct business identities, such as a Distributor–Shop Mapping. A relationship enables only the interactions and permissions expressly allowed for that relationship. It does not transfer ownership or automatically grant broad administrative authority or data access.

### 3.14 Business Authority Scope

**Business Authority Scope** is the business-level authority boundary that identifies the business entities or business areas for which authority may be exercised or assigned. It answers: **“Where may this business-level authority be applied?”** It does not itself grant access to an individual User or define which actions that User may perform.

#### 3.14.1 Business Available Authority Scope

**Business Available Authority Scope** is the set of entities or business areas that a business-level authority is eligible to govern or make available for assignment, after applying Main Portal governance, valid Business Structure, permitted Business Relationships, and all relevant Stable Core constraints; Ownership is not an input. It is the maximum eligible scope from which User-level scope may be assigned. Availability is not an automatic User grant.

#### 3.14.2 User Assigned Authority Scope

**User Assigned Authority Scope** is the specific set of entities, operational units, locations, or business areas explicitly assigned to a User through one or more User Scope Mappings, within a valid User–Business association and subject to the assigning authority's permitted scope. It may cover one entity, selected multiple entities, or the full scope the assigning authority is permitted to assign. Full-scope assignment must be explicit. It must never be inferred from a User's level, title, Role, ownership, business association, parent–child position, Business Available Authority Scope, or any other Mapping. Explicit exclusions may be applied where the governing assignment model permits them.

### 3.15 User

A **User** is an individual account identity that can authenticate to CBMS. A User Account is a system account record, not a global identity that automatically spans multiple Customer Business Architectures. An Owner is not automatically a User, and ownership does not itself create a User Account or grant operational access.

#### 3.15.1 Customer Business User Account boundary

Within the Customer Business Architecture, each User Account must belong to exactly one Organization's Business Architecture. A single User Account must not be associated with two or more Organizations. The account may be authorized for relevant entities and contexts within its own Organization's Business Architecture, subject to the separately governed User Scope Mapping and Permissions rules.

The same natural person may work for more than one Organization. In that case, each Organization must have a separate User Account for that person. Those accounts are separate CBMS account identities, with separate account records, credentials, User Codes, and contact identifiers. An account created within one Organization's Business Architecture must not be used to access or act within another Organization's Business Architecture. The accounts must not be merged into a shared cross-Organization Customer Business User identity.

For the same natural person, the mandatory Email address and any registered optional Mobile Number for one Organization-specific User Account must not be reused for that person’s other Organization-specific accounts. Mobile registration remains optional under §15.11.3. The distinct accounts must maintain their own verified contact details. This Customer Business account-boundary rule does not redefine the separate account and authority arrangements of Main Portal or Sub-Portal Service Provider personnel.

#### 3.15.2 User Code

A **User Code** is a system-generated, immutable, portal-wide unique identifier assigned to each CBMS User Account. It is exactly six characters long and follows this fixed pattern:

- The first two characters must be uppercase English letters A–Z.
- The following four characters must be decimal digits 0–9.
- No spaces, punctuation, lowercase letters, or additional characters are permitted.
- Example format: AB1234.

The User Code must be generated automatically by CBMS. A User, Organization, Service Provider, or administrator must not create, choose, edit, customize, or replace it. The User Code is read-only and may only be viewed by appropriately authorized parties in the relevant account context. It never changes during that account's lifetime and must not be reassigned to another account after termination.

Uniqueness applies across the entire CBMS Portal, not merely within one Organization or Service Provider. Each separate User Account belonging to the same natural person therefore receives a different User Code. The User Code is an identifier, not a password, secret, authenticator, or authorization grant.

The fixed format provides a finite namespace of 6,760,000 possible values (26 × 26 × 10,000). The system must allocate codes with collision-safe uniqueness enforcement, monitor remaining capacity, and never reuse an assigned code. If the available namespace is exhausted, allocation must fail safely; the format must not be silently altered or bypassed.

#### 3.15.3 Initial credential establishment methods

A newly provisioned Customer Business User Account must establish its permanent password through the Organization's configured account-provisioning method. The Organization may configure one of the following modes:

1. **Email Temporary Password:** CBMS generates a temporary bootstrap password and sends it to the account's registered email address. It may be used only to enter the restricted initial password-establishment process. It must not grant normal business access.
2. **OTP Password Setup:** CBMS sends a one-time verification code through an enabled and verified channel—Email, SMS to the registered mobile number, or WhatsApp to the registered mobile number. The User enters the OTP within the CBMS application and, after successful verification, establishes a permanent password. No URL or link is used.
3. **Both Required:** Both the Email Temporary Password method and the OTP Password Setup method must be successfully completed for initial credential establishment. They are cumulative requirements, not alternative choices in this mode.

The selected Organization configuration governs new account provisioning. A configuration change must not silently reset or invalidate the established credentials of existing accounts. Any later re-verification or credential replacement must use a separately authorized credential lifecycle action.

#### 3.15.4 Temporary bootstrap password

A Temporary Password is a single-purpose bootstrap credential. It is not a normal reusable password and must not grant access to business modules, dashboards, business data, or ordinary account functions. It may only establish or resume the restricted password-change process.

If password validation or password storage fails, the Temporary Password must not be revoked solely because that attempt failed. It remains usable only for the restricted password-establishment process until the permanent password is successfully stored, or until the Temporary Password expires or is explicitly revoked. Once the permanent password is successfully stored, the Temporary Password must immediately become invalid and must never be usable again.

Temporary Passwords must be generated securely, transmitted only through the configured email mechanism, never written to application logs, and never stored as plaintext in the database. Passwords must be stored using a suitable adaptive password-hashing mechanism.

#### 3.15.5 OTP and restricted password-setup session

An OTP is a short-lived verification secret issued for a specific User Account and a specific verification purpose. OTPs must be cryptographically generated, protected against guessing and replay, single-use, time-limited, rate-limited, and invalidated after successful verification. OTP values must not be written to application logs or retained as long-term plaintext.

Successful OTP verification may establish a restricted password-setup session that permits only the required permanent-password creation and confirmation actions. If saving the permanent password fails, the User may retry within that restricted session without reusing the already-consumed OTP. If the restricted session expires or is revoked before password establishment succeeds, a new valid OTP verification is required. The restricted session must never grant ordinary business access.

OTP delivery through Email, SMS, or WhatsApp is an approved CBMS capability, but OTP is not assumed to be compromise-proof. The Organization chooses the initial-credential method mode; applicable security controls must mitigate interception, guessing, replay, and account-recovery abuse.

#### 3.15.6 No URL or link transmission

CBMS must never send a URL, hyperlink, clickable link, URL-bearing button, QR code that resolves to a URL, or equivalent link-based action to any person for any reason or through any outbound communication channel. This prohibition applies to all CBMS-generated email, SMS, WhatsApp, notifications, account provisioning, verification, recovery, invitation-like communication, and future communication purposes.

CBMS must not implement invitation links, registration links, activation links, password-reset links, magic-login links, file-download links, or link-based verification. Where a User action or verification is required, the User must open the CBMS application independently and complete the action there using the applicable credentials, OTP, or other approved in-application process. This is a platform-wide, non-overridable White-label security and product rule.

#### 3.15.7 Login identification baseline

The approved login-identification concept is:

User Code + (Enabled Email Address OR Enabled Mobile Number OR Enabled Username) + Password

The User Code identifies the specific User Account across the CBMS Portal, while the accompanying account identifier must belong to that same account. This statement records the required account-identification inputs and is completed by the final Group 04 authentication, session, and client requirements in §15.11. Detailed physical implementation remains subordinate to those approved requirements and must not weaken them.

#### 3.15.8 Approved account-binding architecture

The CBMS User Master is the single authoritative identity table for all User Accounts, including portal-wide User Code allocation and applicable permanent credential identity. Account context is represented through separate, independent bindings for Main Portal Users, Sub-Portal Provider Users, and Organization Customer Users. These bindings do not create separate User Masters and must remain mutually exclusive for one User identity, including the protected installation-bound Main Portal Owner binding.

Authentication, User Code allocation, password hashing and validation, MFA, credential establishment, lifecycle processing, session management, recovery mechanisms, centralized authorization evaluation, and audit infrastructure remain shared core services. Main Portal, Sub-Portal, and Organization account bindings retain independent context-specific governance, eligibility, approval, lifecycle, recovery, and business-policy rules. Distributor and Shop access uses the Organization account architecture and explicit business associations, scope, and authorization; no separate Distributor or Shop User Master or unnecessary account-binding category is introduced.

This approved Separate Account Binding Architecture was confirmed by the project owner on 2026-11-30. Group 04 Decision 04.09 now approves Unified Credential Setup Persistence as the logical architecture while preserving the separate bindings. Physical columns, constraints, migration strategy and physical recovery-persistence details remain implementation decisions, without altering the protected Main Portal Owner recovery architecture in Section 15.9. Apply the approved Group 13 record-purpose, retention, protected security-material cleanup and preservation requirements and the independent recovery architecture in §15.12.8.

Legal Ownership and designated administrative User Accounts are entirely independent. Legal Ownership is not an eligibility condition for designating an administrative account; an administrative account holder need not be a legal Owner, and a legal Owner need not have a User Account. Ownership Changes must not automatically change designated administrative accounts, and User Account creation, replacement, suspension, deactivation, restoration, or termination must not alter legal Ownership Records. Account designation and recovery must not depend on a legal Ownership Link.

### 3.16 Role

A **Role** is a named set of responsibilities or access functions assigned to a User within a defined business context. A Role is not a Business Identity and does not itself expand the business authority scope.

### 3.17 Permission

A **Permission** is an authorization for a User, through an applicable Role or a User-specific assignment, to perform a defined action within an allowed business scope. It answers: **“What may this User do?”**

Examples include View, Create, Update, Delete, Approve, Reject, Export, and Configure. The authoritative catalogue records immutable permission identity, resource/action and executable operation binding. Technical codes are for internal use; all user-facing permission selectors, lists, approval screens and messages use clear English labels (for example, Add User). The catalogue may be extended only through supported development definitions; a display label does not change identity.

### 3.18 Delegated Authority

**Delegated Authority** is a defined grant of authority from a higher-authority business/platform level to an eligible recipient, constrained by the delegator's own authority and by explicit scope, action, limits, and duration.

Every delegation is defined using five dimensions: Who, What, Where, Limits, and Duration.

### 3.19 Configuration

A **Configuration** is a business or operational setting that controls system behaviour within the platform's immutable boundaries and the authority of the business configuring it.

### 3.20 Default, Inheritance, and Override

- **Default Value:** The value established at a governing level when no lower-level permitted override applies.
- **Inheritance:** The top-down application of an applicable higher-level configuration to subordinate businesses.
- **Override:** A permitted, business-specific change to an inherited/default value, within all system-defined non-overridable limits.

### 3.21 Approval Workflow

An **Approval Workflow** is a configurable control that determines whether an action must receive approval, who may approve it, how many approvals are needed, and whether approvals are obtained sequentially or in parallel.

Approval is a control layered on top of permission. Approval does not create a permission that the initiating User does not possess.

### 3.22 Business Data Isolation

**Business Data Isolation** means that business records and information are separated by their owning business/Tenant context and are accessible only through valid authority, User access, Permission, and relationship rules. A common owner, Service Provider, network membership, or mapping does not by itself merge separate data boundaries. Explicitly authorized access is limited to its approved purpose and scope; it does not merge the underlying businesses' data boundaries.

### 3.23 Applicability

**Applicability** defines the business contexts, entity types, scopes, conditions, actions, Users, Roles, or operating circumstances to which a feature, configuration, policy, permission, or workflow applies. Applicability must be explicit enough to prevent a rule intended for one business context from unintentionally affecting another.

### 3.24 Customization

**Customization** is an authorized adaptation of permitted product behaviour, presentation, workflow, or operational choices to meet a business's legitimate requirements. Customization must remain within Main Portal governance, the applicable authority and permission model, and all Stable Core constraints. It does not mean changing immutable platform rules or another business's data or settings.

### 3.25 Business Structure Hierarchy and Structural Integrity

**Business Structure Hierarchy and Structural Integrity** is the strict, non-configurable rule governing the permitted structural levels, entity placement, and parent–child relationships among Main Portal, Sub-Portal, Organization, Distributor, and Shop. Only explicitly valid structures defined by the CBMS business model are permitted. A structurally invalid arrangement cannot be created, configured, customized, delegated, or overridden into validity.

The following arrangements are expressly invalid: a Distributor placed under a Shop; an Organization placed under a Distributor; a Distributor or Shop existing independently without belonging to an Organization's business structure; and a Distributor or Shop assigned to more than one Parent Organization. Every Distributor and Shop must have exactly one direct Parent Organization. The hierarchy must not be inverted, bypassed, or treated as an arbitrary user-configurable tree.

This is a business-structure rule only. It has no meaning or application in cryptography, encryption, encryption-key management, or key derivation. The service-provider relationship, Organization business structure, ownership relationship, and Distributor–Shop business mapping remain distinct relationship views; one must not be inferred from another.

### 3.26 Mapping

**Mapping** is a typed, purpose-specific, explicitly established association between defined source and target entity types or contexts. The unqualified term does not imply a particular pair of entity types, direction, purpose, eligibility, authority, or effect. Every Mapping type must have its own definition of purpose, endpoints, direction, cardinality, eligibility, authorization, lifecycle, effective dates, applicable History, and access controls. Rules for one Mapping type must not be generalized to another.

**Distributor–Shop Mapping** is one specific Business Relationship Mapping type defined in Section 12. It is not the universal Mapping model and does not limit Mapping or Assignment capabilities elsewhere in CBMS. Other separately defined types may associate other eligible CBMS entity types or contexts, including Main Portal, Sub-Portals, Organizations, Distributors, Shops, Users, GST Registrations, and future approved entity types. This illustrative list does not itself authorize any association. Where ambiguity is possible, use a complete qualified term such as Distributor–Shop Mapping, User Scope Mapping, or GST Registration Assignment.

### 3.27 User Scope Mapping

**User Scope Mapping** is the explicit assignment relationship identifying the CBMS entities, operational units, locations, or business areas within which a specific User may act, within a valid User–Business association and the assigning authority's permitted scope. Business Available Authority Scope defines the business-level authority boundary; it does not automatically assign every eligible entity or location to every User. User Scope Mapping determines the specific scope assigned to that User. Full-scope assignment must be deliberate and explicit. Roles and Permissions independently determine permitted actions within the assigned scope.

### 3.28 Domain History

**Domain History**, also called Business History or History in a specific domain, is the structured, chronological record of meaningful business events and changes for one defined domain object or relationship, maintained for business reference. Each History record set must contain only events and information belonging to that domain. For example, GST Registration History records GST Registration changes and must not contain unrelated User ID or User profile changes.

History is distinct from the Audit Trail. It is maintained throughout the existence of the relevant Business Identity/business context and must not be routinely purged while that business remains in existence. Business-lifetime retention remains mandatory except through authorized permanent disposal of the relevant business or a narrowly verified mandatory legal exception for targeted affected personal data under Group 13 §13.10. Such treatment must preserve non-affected Domain History and essential lawful evidence; a generic account-deletion request is not authority to destroy a business or its history. History visibility is controlled by its own business permissions and scope; it is not automatically restricted to Audit Trail administrators.

### 3.29 Audit Trail

**Audit Trail** is the comprehensive, chronological record of system events and activities across CBMS, including successful and failed actions, changes, access and authentication events, administrative operations, approvals, security events, and other system or User activities required to reconstruct what happened, when, in which context, by whom or by what process, and with what outcome. It may contain events from multiple domains in chronological order; it is not divided into business-facing domain Histories.

Audit Trail access is separately permissioned and more restricted than ordinary business History access. Its retention is governed by a separate retention and archival policy. Audit Trail records are not required to be retained permanently in every case, subject to applicable legal, regulatory, contractual, and security requirements.

### 3.30 GST Taxpayer Profile

A **GST Taxpayer Profile** represents the actual person or legal entity registered, or intended to be registered, as a taxpayer under applicable GST law. It is distinct from Owner ID, Business Identity, User ID, and every CBMS portal or business entity record.

### 3.31 GST Registration

A **GST Registration** is a specific registration granted to a taxpayer under applicable GST law and identified by its GSTIN or other applicable registration identifier. Each registration is an independently identifiable record with its own jurisdiction, registration particulars, official status, effective dates, and statutory consequences.

### 3.32 GST Registration Assignment

A **GST Registration Assignment** is the explicit, typed association by which a specific GST Registration is associated with an eligible CBMS entity, operational unit, location, or transaction context for a defined GST purpose, subject to verified taxpayer identity, lawful registration coverage, applicable tax rules, and Main Portal governance. Its target is not restricted to Distributor or Shop. It may be any CBMS entity type or context enabled by Main Portal, including Main Portal, Sub-Portal, Organization, Distributor, Shop, or another approved current or future context. This list is illustrative, not an automatic eligibility grant.

### 3.33 Place of Business

A **Place of Business** for GST purposes is a location recognized and recorded in relation to a GST Registration under applicable GST law and official registration records. A CBMS operational location is not automatically a GST-registered Place of Business merely because it exists in the Business Structure or participates in a Mapping.

### 3.34 Business Entity Lifecycle

**Business Entity Lifecycle** is the governed progression of a Business Entity through its permitted operational states, including creation, verification where required, activation, suspension, deactivation, closure, and subsequent archival. Entity Lifecycle is distinct from Subscription Lifecycle, User Account Lifecycle, Business Relationship Lifecycle, Service Provider Relationship Lifecycle, and other domain-specific lifecycles. Ownership Registry information and Ownership Change History are independent informational records, not an operational lifecycle (§5.3).

### 3.35 Lifecycle Operation

A **Lifecycle Operation** is one authorized, identifiable action that changes the lifecycle state of an entity and, where an approved cascade policy applies, the state of its affected structural children or relationships. A Lifecycle Operation has its own unique operation identifier, initiating context, reason, actor or system process, approval where required, effective time, outcome, and related snapshot reference.

### 3.36 Lifecycle Operation Snapshot

A **Lifecycle Operation Snapshot** is an immutable record of the relevant pre-operation state of the entities and relationships within the scope of a Lifecycle Operation. It records enough information to identify which objects were changed by that operation, which objects were already in a different state, and what state must be considered for a safe restoration. Any Ownership information in the snapshot is historical context only; restoration must not overwrite a later authorized Ownership Change. It is not a database backup and does not replace Domain History or Audit Trail.

### 3.37 Parent-Caused Cascade

A **Parent-Caused Cascade** is an explicitly defined lifecycle effect in which a state change to a Parent Organization causes specified state changes to its direct structural Distributor and Shop children and to specified relationships involving those children. It applies only where the relevant lifecycle policy expressly defines the cascade. It must not be inferred for Service Provider relationships or unrelated Business Relationships.

### 3.38 Lifecycle Restoration

**Lifecycle Restoration** is the controlled reversal of state changes caused by a specific earlier Lifecycle Operation. Restoration uses that operation's immutable snapshot and operation identity. It restores only objects changed by that operation and must not overwrite a pre-existing state or a later independent lifecycle change. Independent Mapping reactivation is governed by the current eligibility and causation requirements of §12.6; a snapshot does not itself authorize a Mapping state transition.

### 3.39 Commercial Account

A **Commercial Account** is the commercial contract and billing reference through which a customer receives CBMS services from one Service Provider. It identifies the applicable contracting/billing context and may have one or more Subscriptions. It is not an Owner ID, User Account, Business Identity, or Business Structure entity.

### 3.40 Plan and Plan Version

A **Plan** is a configurable commercial package of CBMS service entitlements and commercial terms. A **Plan Version** is an identifiable, published version of that Plan with its own defined features, Entitlements, Usage Limits, compatibility rules, and commercial terms. Published Plan Versions are preserved for historical Subscription interpretation; changing a published Plan requires a new version rather than silently changing existing contractual meaning.

### 3.41 Subscription

A **Subscription** is the time-bounded or continuing service agreement applied to an explicit Subscription Subject and Commercial Account under a particular Plan Version and its approved Add-ons, applicable coverage, billing terms and effective dates (§14.1-A). Subscription status controls service entitlement availability; it does not itself create User access, action Permissions, ownership, or Business Entity lifecycle changes.

### 3.42 Organization-wide Subscription Coverage

**Organization-wide Subscription Coverage** identifies the Organization Subscription's covered Organization and all eligible existing and future structural Distribution Units and Shops/Business Units. Coverage is not inferred across Organizations from Ownership, Parent–Child structure, Service Provider association, User association or Business Mapping; eligible newly created Business Units are covered automatically under the Organization-wide model, without mandatory per-child commercial assignments.

### 3.43 Entitlement

An **Entitlement** is a defined feature, service capability, or permitted product capacity made available through the applicable eligible Subscription and supported commercial sources; Customer Organization-wide Coverage applies where relevant (§14.4). An Entitlement does not replace User Assigned Authority Scope or action Permissions.

### 3.44 Usage Limit

A **Usage Limit** is a measurable upper bound or threshold for an Entitlement, such as a quantity, capacity, transaction count, storage amount, or other governed usage metric. Its measurement scope, period, aggregation, and enforcement behaviour must be explicitly defined.

### 3.45 Add-on

An **Add-on** is a separately defined and versioned commercial extension that may add or extend specified Entitlements or Usage Limits beyond the base Plan. It is not a hard-coded package. A dependent Add-on requires compatible eligible Plan and Subscription terms; an expressly eligible independent one-time service follows §14.3-A.

### 3.46 Invoice

An **Invoice** is a financial document recording a charge or amount due under a Commercial Account or Subscription arrangement. Invoice status and settlement are separate from Subscription service status.

### 3.47 Payment

A **Payment** is a financial settlement transaction made against an Invoice or another valid commercial obligation. Payment processing status, Invoice status, and Subscription status are separate records and must not be conflated.

---

### 3.48 Platform-wide Services

**Platform-wide Services** is the distinct Architecture Layer and Capability Group that provides shared, governed capabilities for use across multiple CBMS business-management modules and authorized service-provider, Tenant, and business contexts. It supports common responsibilities without taking ownership of the relevant Business Module's domain rules or authoritative business records.

### 3.49 Platform-wide Service Scope

A **Platform-wide Service Scope** classifies the ecosystem or business context in which a Platform-wide Service is governed, made available, or applied. The approved scopes are Ecosystem-wide, Service Provider-scoped, Tenant-scoped, and Business-context-scoped. A Service Scope is not Business Authority Scope, User Assigned Authority Scope, ownership, or a Permission and does not itself grant access.

### 3.50 Service Category Group

A **Service Category Group** is a high-level classification grouping related Platform-wide Service Categories by their broad architectural responsibility. The approved groups are Platform Foundation Services, Shared Functional Services, and Platform Operations & Governance Services.

### 3.51 Service Category

A **Service Category** is a governed functional grouping of related Platform-wide Service responsibilities within one approved Service Category Group. The approved Category taxonomy and responsibility boundaries are defined in Section 6A.

### 3.52 Platform-wide Service

A **Platform-wide Service** is a defined shared responsibility or cohesive service offering within an approved Service Category. It has an explicit purpose, scope, consumers, inputs/outputs, ownership, policy boundaries, and service contract. It is a conceptual architecture responsibility and does not imply a separate deployment unit.

### 3.53 Service Capability

A **Service Capability** is a specific function or operation made available by a Platform-wide Service to its authorized consumers under the applicable service contract, Service Scope, and authorization controls.

### 3.54 Global Business Settings

**Global Business Settings** is the governed set of shared India-specific business and regional defaults, preferences, and reference settings made available across eligible CBMS contexts. It provides common defaults and presentation/reference conventions; it does not take ownership of domain-specific business rules, statutory determinations, or authoritative records belonging to Business Modules.



### 3.55 Accounting Management

**Accounting Management** is an independent Business Module responsible for the governed recognition, classification, recording, posting, control, reconciliation, and financial reporting of the financial effects of business activities within its defined Accounting Contexts and Books of Accounts. It owns its Accounting Policies, Chart of Accounts, Account Groups, Ledger Accounts, Voucher Types, Accounting Vouchers, Journal Entries, Ledger Postings, Accounting Period controls, and authoritative accounting records. It does not take ownership of the originating business transactions or domain rules of other Business Modules.

### 3.56 Accounting Context

An **Accounting Context** is the governed business and legal scope within which one or more Books of Accounts are maintained. It identifies the accountable Business Identity and Legal Identity, applicable Professional Identity or operating scopes, accounting purpose, governing Accounting Framework and Policies, authorized Books, and applicable authority and access boundaries. An Accounting Context is not automatically identical to an Organization, Tenant, Distributor, Shop, Service Provider, Owner, or User.

### 3.57 Book of Accounts / Accounting Book

A **Book of Accounts** or **Accounting Book** is a governed, internally coherent set of accounting records for a defined accounting purpose and accountable legal/business context. It includes its Chart of Accounts, Accounting Vouchers, Journal Entries, Ledger Postings, Accounting Periods, balances, and required supporting references. A statutory Book must have exactly one accountable Legal Identity. Separate Legal Identities must not share or merge their authoritative statutory Books. Additional management or purpose-specific Books may be maintained only with an explicit purpose, policy, ownership, and reconciliation relationship that prevents competing or conflicting authoritative records.

### 3.58 Accounting Framework

An **Accounting Framework** is the set of accounting standards, presentation requirements, recognition and measurement principles, and related authoritative guidance applicable to a particular Accounting Context or Book. For Indian businesses, the applicable framework may include Indian Accounting Standards (Ind AS), Accounting Standards (AS), or another framework permitted or required for the relevant entity and purpose under applicable Indian law and authoritative regulation. Framework applicability is determined by the actual legal and regulatory status of the entity; it is not an unrestricted User preference.

### 3.59 Accounting Policy

An **Accounting Policy** is a governed selection or application of permitted accounting principles, recognition methods, measurement methods, classifications, and presentation practices within the applicable Accounting Framework. Policies must be effective-dated, versioned, authorized, and consistent with mandatory legal and framework requirements. A configurable policy cannot override an applicable statutory or regulatory requirement.

### 3.60 Accounting Basis

An **Accounting Basis** determines when financial effects are recognized in the Books of Accounts. The default recognition basis for CBMS's general-purpose Accounting Books is accrual basis. A cash basis or other permitted treatment may be used only for an entity, report, or purpose for which the applicable law and Accounting Framework allow it and an authorized, effective-dated Accounting Policy expressly enables it. A cash-oriented report or view must not silently change the authoritative recognition basis of statutory Books.

### 3.61 Chart of Accounts

A **Chart of Accounts** is the governed, hierarchical classification structure used by an Accounting Book to organize its Account Groups and Ledger Accounts. It supports standardized baseline classifications and authorized business-specific extensions without weakening the minimum classification, reporting, and integrity requirements of the applicable Accounting Framework.

### 3.62 Account Group

An **Account Group** is a classification node within a Chart of Accounts under which one or more subordinate Groups or Ledger Accounts are organized according to their accounting nature and reporting treatment. Groups may be hierarchical. System-defined foundational classifications remain protected; authorized business-specific Groups may be added within the applicable framework and reporting rules.

### 3.63 Ledger Account

A **Ledger Account** is an individual account within a Chart of Accounts to which one or more Accounting Entries are posted and from which balances and transaction histories are derived. A Ledger Account may be associated with a relevant Business Identity, Customer, Supplier, Bank Account, Tax reference, or other domain record, but such association does not transfer ownership of that source record to Accounting.

### 3.64 Voucher Type

A **Voucher Type** classifies an Accounting Voucher by its accounting purpose and governs its permitted structure, numbering, validation, approval, and posting behaviour. CBMS may provide protected system-defined Voucher Types and allow authorized, governed custom Voucher Types. A custom Voucher Type must inherit or explicitly satisfy mandatory Accounting Controls and cannot bypass Double-entry, authorization, or source-domain rules.

### 3.65 Accounting Voucher

An **Accounting Voucher** is an authoritative Accounting record representing a recognized financial transaction, adjustment, opening entry, or other permitted accounting event within a Book of Accounts. It has a Voucher Type, date and period references, one or more Accounting Entry Lines, supporting references, provenance, and a controlled lifecycle. A Voucher may originate from an authorized manual accounting action or from a source transaction owned by another Business Module. It is not automatically the same record as a Sales Invoice, Purchase Invoice, Payment, POS receipt, or other originating business document.

### 3.66 Accounting Entry / Journal Entry

An **Accounting Entry** or **Journal Entry** is the balanced set of debit and credit lines representing the accounting effect of an Accounting Voucher. Each line identifies its Ledger Account, debit or credit amount, applicable Accounting Book, and permitted analytical or source references. One Voucher may contain multiple debit and credit lines. The total debit and total credit of every posted entry set must balance.

### 3.67 Posting

**Posting** is the controlled act by which a validated and, where required, approved Accounting Voucher becomes part of the authoritative balances and transaction history of its Book of Accounts. Draft, validated, pending-approval, posted, and reversal/correction conditions are distinct. Posted records must not be silently overwritten or destructively edited; corrections must preserve the original record and use authorized reversal, adjustment, or correction records.

### 3.68 Sub-ledger and Outstanding Allocation

A **Sub-ledger** is a detailed accounting record set that supports and reconciles to a corresponding control Ledger Account, such as customer receivables or supplier payables. **Outstanding Allocation** links receipts, payments, credit notes, advances, and other permitted settlement amounts to the relevant open references or obligations. It may include bill-wise references such as new reference, against reference, advance, and on-account allocation. The original commercial invoice or obligation remains owned by its originating Business Module.

### 3.69 Cost Centre

A **Cost Centre** is an Accounting analytical unit used to attribute, accumulate, and report income or expenditure for a department, branch, project, activity, person, operating unit, or other approved management dimension. A Cost Centre is not a Business Entity, Legal Identity, Structural Parent/Child relationship, Tenant, Ownership Link, or User Scope.

### 3.70 Cost Category

A **Cost Category** is a governed analytical classification that enables parallel or alternative allocation of eligible income and expenditure across defined Cost Centres or equivalent analytical units. It does not create a new Business Entity or change the authoritative ownership of the underlying transaction.

### 3.71 Accounting Dimension

An **Accounting Dimension** is an approved analytical attribute used to classify, allocate, filter, or report Accounting Entries beyond the Ledger Account itself. Cost Centres and Cost Categories are supported forms. Additional dimensions may be introduced through governed extensions, with explicit applicability, validation, security, and reporting rules.

### 3.72 Accounting Period

An **Accounting Period** is a defined time interval within an Accounting Book for recognizing, organizing, reviewing, closing, and reporting accounting activity. It is governed by the applicable Financial Year, Accounting Framework, statutory requirements, and authorized Accounting Policies. The shared default Financial Year remains 1 April through 31 March, subject to the existing rules in Section 6B.

### 3.73 Reconciliation

**Reconciliation** is a controlled comparison of two or more relevant records, balances, statements, or transaction sets to identify agreement, timing differences, omissions, duplicates, and exceptions. Accounting owns the reconciliation of its Ledger and accounting records; source records such as bank statements, payment settlements, tax determinations, or inventory valuation remain owned by their respective domains.

### 3.74 Accounting Data Migration

**Accounting Data Migration** is the governed transfer of existing accounting masters, opening balances, transactions, and supporting references from a prior Accounting System or source into CBMS. It includes source identification, mapping, staging, validation, exception handling, reconciliation, authorized acceptance, provenance, and duplicate protection. Migration does not imply that every source record is accepted as valid or posted automatically.

### 3.75 Accounting Data Export and Audit Data Package

**Accounting Data Export** is the controlled provision of Accounting records, reports, and related permitted references in a selected structured or human-readable format. An **Audit Data Package** is a scoped, traceable collection of Accounting records and authorized cross-domain supporting information prepared for an authorized auditor or other permitted recipient. It is not, by itself, an audit opinion, certification, or statutory filing.

### 3.76 External Accounting Data Exchange Model

The **External Accounting Data Exchange Model** is the separate compatibility and transformation boundary through which CBMS exchanges data with external Accounting Systems. It defines external representations, format/version compatibility, mappings, transformations, source identifiers, import/export validation, and exchange provenance. It is not the authoritative Accounting Domain Model and does not own accounting rules or Books of Accounts.

### 3.77 Tally Data Exchange Model

The **Tally Data Exchange Model** is an optional, vendor-specific exchange profile used only when a CBMS customer requires supported data transfer to or from Tally. It describes the relevant Tally-side representations, identifiers, fields, formats, and version-specific exchange behaviour needed for that selected exchange scope. It is not a mandatory CBMS platform capability, a template for CBMS's canonical Accounting Model, or a requirement to reproduce Tally concepts, workflows, customizations, or internal structures. Tally-specific details remain confined to the optional exchange boundary.

### 3.78 Tally Compatibility Adapter

A **Tally Compatibility Adapter** is an optional, governed connector that may be provided when a customer needs a supported Tally data-import or data-export path. It translates only the selected, documented, supported exchange data to or from the relevant canonical CBMS domain contracts. It is subject to Platform-wide Integration & API, Security, Authorization, and Audit safeguards and the receiving Module's ownership and validation rules. Its existence does not require every CBMS deployment or customer to use Tally, and does not imply full Tally feature, customization, workflow, or native-backup compatibility.

### 3.79 Fixed Asset Accounting

**Fixed Asset Accounting** is the Accounting responsibility for the financial recognition and accounting records of eligible fixed assets, including acquisition cost, capitalization, depreciation, impairment, revaluation where applicable, disposal, and related ledger treatment. Physical asset custody, maintenance, assignment, and operational tracking are separate responsibilities and are not transferred to Accounting merely because an asset has an Accounting record.

### 3.80 Management Accounting

**Management Accounting** is the use of authoritative accounting and relevant operational information for internal cost, margin, profitability, and financial-performance analysis and decision support. Accounting owns the integrity and meaning of the accounting actuals it supplies. Enterprise planning, budget creation, forecasts, targets, and their approval workflows remain with the appropriate planning responsibility/module; they do not become Accounting records merely because they are compared with actuals.



### 3.81 Business Module Catalogue

The **Business Module Catalogue** is the governed, authoritative classification of independent Business Modules in CBMS. Each entry identifies its independent business responsibility, domain rules, authoritative data ownership, functional boundaries, operational responsibility, contracts, dependencies, applicability, and extensibility. A capability, feature, menu, report, screen, integration, application client, or shared data model does not qualify as a Business Module merely because it is sizeable or separately named. Module/resource/action definitions and supported Entity Types are established at development time, not editable runtime applicability. For each supported resource/action combination its corresponding permission must be available in the authoritative catalogue. Module availability and commercial entitlement are distinct controls governed by Section 14.4.

### 3.82 Shared Domain Model

A **Shared Domain Model** is a canonical conceptual model, reference structure, or data contract reused by two or more Business Modules or platform capabilities. It defines common meaning and interoperability without automatically becoming a separate Business Module, shared database, universal master-data owner, or unrestricted data-access layer. Every Shared Domain Model must identify the authoritative owner of each source entity or field, permitted consumers, allowed operations, provenance, and applicable context/security boundaries.

### 3.83 Shared Model Contract

A **Shared Model Contract** is the governed agreement defining the meaning, identity, references, permitted state changes, validation, versioning, compatibility, and ownership rules for a Shared Domain Model or cross-Module interaction. A contract must prevent consumers from silently redefining or taking ownership of source-domain data.

### 3.84 Internal Platform Capability

An **Internal Platform Capability** is a reusable capability provided within the CBMS Platform-wide Services Architecture for use by multiple Business Modules, portals, or authorized contexts. Examples include User/Identity lifecycle support, Authentication, Role and Permission evaluation, Configuration, Approval execution, Notification, Audit/History infrastructure, Event & Messaging, and shared API execution. An Internal Platform Capability is not automatically a Business Module and does not take ownership of the consuming Business Module's domain rules or records.

### 3.85 External Connectivity Capability

An **External Connectivity Capability** enables authorized interaction between CBMS and an application, device, independent system, external service, or separately governed portal. It includes adapters, application-client interfaces, data exchange, synchronization, federation, and integration contracts. It is provided through the existing Platform-wide Integration & API and Event & Messaging categories, while each Business Module retains its domain-specific transformation, validation, and data ownership.

### 3.86 Application Client

An **Application Client** is a user-facing or system-facing application that accesses CBMS capabilities through authorized interfaces. Examples include the CBMS Web Portal, a first-party desktop application, a first-party mobile application, a warehouse handheld application, or an authorized third-party client. An Application Client is an access/presentation channel, not a Business Module or independent source of truth for CBMS business data.

### 3.87 External System

An **External System** is an application, service, platform, device-management system, Accounting System, partner portal, or other system that is outside the authoritative CBMS application/domain boundary for the interaction in question. A first-party CBMS desktop/mobile client is an Application Client; it is not automatically an independent External System merely because it runs on a separate device.

### 3.88 Portal Interoperability

**Portal Interoperability** is the governed exchange, federation, or synchronization of selected data and events between separately operated portal instances or portal ecosystems. It does not merge their identity, authority, Tenant boundaries, source records, or ownership. Each exchanged data set must have a designated source of truth, permitted purpose, direction, recipient, mapping, synchronization policy, provenance, and conflict-resolution rule.

### 3.89 Product/Item Reference Model

The **Product/Item Reference Model** is the shared canonical model and contract through which eligible Business Modules identify and reference products, services, product variants, trade packaging configurations, and other governed commercial or operational items. Its core identity structure distinguishes a Product Definition from its Product Variants and from individual physical instances. It also supports optional product-family/group and classification relationships, typed identifiers, machine-readable data carriers, packaging and unit-of-measure references, product attributes, lifecycle/version references, and authorized source/provenance mappings.

Product/Item Management is the authoritative owner of Product Definitions, Product Variants, product/variant attributes and classifications, product-level and variant-level identifiers, and Product/Item catalogue lifecycle where that Business Module is enabled. The Product/Item Reference Model is nevertheless a Shared Domain Model: Sales, Purchase, POS, Inventory, Warehouse Management, Asset Management, and other eligible domains consume the references through explicit contracts and retain ownership of their own transactions and domain facts. Inventory owns stock quantities, stock states, stock valuation, and operational batch/serial traceability; Warehouse owns physical placement and warehouse execution; neither may redefine the core Product/Variant identity. A Product/Item reference does not imply ownership, stocking, saleability, purchaseability, availability, or physical existence.

### 3.90 Inventory Position Model

The **Inventory Position Model** is the governed representation of stock held or controlled for an accountable Business Context, including the relevant product/item reference, quantity, unit, stock status, ownership/custody distinction where applicable, and permitted batch, serial, expiry, condition, reservation, and location references. Inventory Management owns the authoritative stock ledger, quantities, stock states, and valuation rules. Warehouse Management contributes authoritative physical placement and execution references through an explicit contract.

### 3.91 Warehouse Management

**Warehouse Management** is an independent Business Module responsible for the governed physical and operational management of warehouse facilities and warehouse work. It owns the warehouse layout and location hierarchy, storage areas, racks, shelves, bins, handling-unit placement, warehouse work queues/tasks, receiving, putaway, replenishment, picking, packing, staging, dispatch, returns handling, and related execution records within its authorized scope. It does not own Product Master definitions, enterprise-wide stock valuation, or the authoritative Inventory Ledger.

### 3.92 Warehouse Facility

A **Warehouse Facility** is a defined physical or authorized third-party facility or operating site used for receiving, storing, handling, or dispatching goods. Its location, operational controller/operator, property/occupancy relationship, and stock ownership/custody arrangements are separate attributes and must not be collapsed into one internal/external flag.

### 3.93 Storage Location and Storage Bin

A **Storage Location** is a defined physical or logical place at which inventory may be held or handled, such as a warehouse, storage area, zone, rack, shelf, cabinet, or bin. A **Storage Bin** is the smallest independently addressable storage position where the model requires bin-level control. The physical hierarchy is configurable and may omit levels not relevant to a particular facility.

### 3.94 Handling Unit

A **Handling Unit** is a uniquely identifiable physical grouping or carrier of goods, such as a pallet, carton, tote, container, or other permitted handling package, whose contents and movements may be tracked as a unit. A Handling Unit is not itself a product, stock owner, warehouse location, or accounting ledger.

### 3.95 Warehouse Workstation / Counter

A **Warehouse Workstation** or **Warehouse Counter** is a defined operational work point used for activities such as receiving, inspection, picking, packing, returns, issuance, or dispatch. A counter is not automatically a storage bin or inventory location. Where stock is physically held at a counter, the relevant temporary or fixed stock-holding position must be separately identified and linked.

### 3.96 Warehouse Custody

**Warehouse Custody** identifies which party physically controls, stores, or handles goods at a particular time and facility. Custody is distinct from Legal Ownership of the goods, Inventory valuation ownership, facility property ownership, and the right to access or manage the warehouse. External/third-party storage does not by itself transfer stock ownership or grant access to another business's data.

### 3.97 Source Transaction Reference

A **Source Transaction Reference** is a stable, typed reference from one Business Module's record to an originating record owned by another Module or External System. It preserves source identity, provenance, context, and traceability without copying or transferring the source record's ownership.

### 3.98 External Identifier Mapping

An **External Identifier Mapping** links a CBMS identifier to an identifier used by a specified External System, portal, data source, or exchange version. It must identify the source/target system and context, object type, mapping validity, and lifecycle. An external identifier must not be treated as a CBMS primary identity or as an authorization grant.

### 3.99 Synchronization Contract

A **Synchronization Contract** defines how selected records or events are shared between systems, including the source of truth, permitted data scope, direction, initial/full and incremental exchange, frequency or trigger, versioning, duplicate handling, idempotency, ordering where required, conflict resolution, deletion/retention propagation, reconciliation, and failure recovery. Synchronization does not imply unrestricted two-way write access.

### 3.100 Business Location Reference

### 3.101 Inventory Management

**Inventory Management** is an independent Business Module responsible for authoritative stock quantities, stock status, reservations/availability, inventory movements, reconciliation, and valuation within its authorized Business Contexts. It consumes Product/Item references and, where advanced Warehouse Management is enabled, warehouse-location and physical-execution references. It does not own core Product/Item definitions or advanced warehouse layout and execution.

### 3.102 Inventory Transaction / Stock Movement

An **Inventory Transaction** or **Stock Movement** is an authorized record of a change to inventory quantity, status, ownership/custody attribution, or accountable stock location. It is owned by Inventory Management and must preserve the source transaction or physical-execution reference that justifies the change. A Warehouse task or physical handling event is not automatically an accepted Inventory Stock Movement.

### 3.103 Inventory Status

An **Inventory Status** classifies stock availability or condition, such as available, reserved, blocked, damaged, quarantined, under inspection, or otherwise restricted. Status definitions, transition rules, and availability effects are owned by Inventory Management. A Warehouse location or task status does not by itself determine the authoritative Inventory Status.

### 3.104 Warehouse Work Task

A **Warehouse Work Task** is an authorized operational instruction or execution record for a physical warehouse activity such as receiving, inspection, putaway, replenishment, picking, packing, staging, loading, dispatch, returns handling, or internal relocation. Warehouse Management owns its task lifecycle and physical completion evidence. A task request or completion does not by itself post an Inventory Stock Movement.

### 3.105 Warehouse Storage Type / Section

A **Warehouse Storage Type** classifies a storage area by its physical or operational characteristics, constraints, or use. A **Warehouse Storage Section** groups storage positions within a relevant type or area by shared attributes or putaway/picking purpose. These are optional hierarchy levels, used only where the facility's operational design requires them.

### 3.106 Internal Warehouse Facility

An **Internal Warehouse Facility** is a facility or storage operation managed or directly operated by the accountable business or an authorized part of its operating organization. "Internal" describes an operational/control relationship for the specified scope; it does not automatically establish property ownership, inventory ownership, Legal Identity, or User access.

### 3.107 External / Third-party Warehouse Facility

An **External / Third-party Warehouse Facility** is a facility operated, controlled, or provided by an independent party, such as a third-party logistics provider, partner, supplier, customer, or public warehouse operator. Its relationship to CBMS and the business must be explicitly identified. External status does not transfer Inventory ownership, Book ownership, Tenant data rights, or authority to the operator.


A **Business Location Reference** is a reusable reference to a business operating location, address, site, branch, or facility. It does not automatically represent a Warehouse Storage Location, Storage Bin, POS Counter, User Scope, Legal Identity, or Business Entity. Domain-specific location models may specialize the reference while retaining their own authoritative location semantics.


### 3.108 Product Definition

A **Product Definition** (or **Product**) is the canonical catalogue-level definition of a product or service that describes the common identity and characteristics shared by its Product Variants. It may represent a tangible good, service, non-stock item, or another eligible commercial/operational offering. It is not, by itself, an individual physical unit, inventory balance, price, transaction, or proof that the product is offered or stocked by a particular business.

### 3.109 Product Variant

A **Product Variant** is a distinct, configured form of a Product Definition whose selected characteristics make it meaningful to identify separately for one or more applicable business purposes, such as purchasing, selling, stocking, fulfilment, or service delivery. A Product Variant is the normal operational item reference when a transaction or stock record must identify the specific form involved. A Product Variant is a defined type/configuration, not an individual physical occurrence. A Product with no meaningful variation must still be usable through one standard/default variant representation; the interface may present that as a simple Product without requiring the User to manage variant complexity.

### 3.110 Product Family, Group, and Classification

A **Product Family** or **Product Group** is an optional grouping relationship used to associate related Product Definitions for catalogue, commercial, technical, reporting, or navigation purposes. A **Product Classification** assigns a Product or Product Variant to a governed taxonomy, category, class, collection, or other classification scheme. These groupings and classifications are not Product identity levels, are not required parent records, and do not imply a single universal product hierarchy. A Product may participate in multiple independently governed groupings or taxonomies where permitted.

### 3.111 Product/Item Identifier

A **Product/Item Identifier** is a typed identifier value associated with a specified Product Definition, Product Variant, Trade Packaging Configuration, physical instance, component, batch/lot, or other explicitly supported subject. Each identifier type defines its issuing authority or namespace, applicable subject level, format and validation, uniqueness scope, permitted purpose, provenance, and lifecycle. Identifiers may include CBMS internal record IDs, business Product Codes, Item Codes, SKUs, PLUs, manufacturer model/part numbers, supplier/customer item codes, GTINs, and other approved internal, industry, regulatory, or external-system identifiers. These types are not interchangeable and do not all have the same uniqueness or allocation rules.

### 3.112 Data Carrier / Barcode

A **Data Carrier** is a machine-readable representation or physical carrier used to capture one or more identifiers and/or structured data attributes. It may include a one-dimensional barcode, two-dimensional symbol such as a DataMatrix or QR Code, RFID tag, NFC tag, or another supported carrier. A **Barcode** is one type of optical machine-readable Data Carrier. The carrier/symbology (for example EAN-13, UPC-A, Code 128, GS1-128, ITF-14, GS1 DataMatrix, or QR Code) is distinct from the identifier scheme and data values it encodes. A carrier is not automatically a unique Product Identifier.

### 3.113 Product/Item Instance

A **Product/Item Instance** is one individual physical or otherwise separately identifiable occurrence of a Product Variant or component. It may be represented as an individual CBMS record when unit-level identity or traceability is required, or remain implicit within quantity-based Inventory where no individual instance record is required. A Product/Item Instance may carry multiple identifiers issued by different parties or identifying different aspects of the same unit. Identifiers that belong to a separately identifiable component or interface must be associated with that component/interface subject rather than incorrectly treated as the identity of the complete unit.

### 3.114 Batch / Lot

A **Batch** or **Lot** is a group of Product Variant units identified by a common production, procurement, quality, traceability, or other governed grouping reference. A batch/lot may carry attributes such as manufacture date, expiry/best-before date, source, quality status, or supplier batch reference. A lot identifies a group and does not, by itself, identify each individual unit within that group.

### 3.115 Trade Packaging Configuration

A **Trade Packaging Configuration** is a defined packaging or trade-unit arrangement for a Product Variant, such as each/unit, inner pack, box, case, carton, or pallet-level trade configuration. It may define contained quantity, unit-of-measure conversion, packaging materials, dimensions, weight, permitted handling, and applicable product/trade identifiers. It is distinct from the underlying Product Variant and from a Warehouse Handling Unit. A packaging configuration may be separately identified, ordered, priced, sold, purchased, or stocked where the business and applicable standards require it.

### 3.116 Product Bundle / Kit

A **Product Bundle** or **Kit** is a defined commercial or operational composition of one or more Product Variants and/or Trade Packaging Configurations. Its composition may be fixed or governed by permitted alternatives, and may be physically pre-packed/assembled or virtually grouped for an offer or order. A bundle/kit is not automatically a Product Variant, a Trade Packaging Configuration, a manufacturing bill of materials, or a Warehouse Handling Unit; its identity, composition, stock treatment, and fulfilment behaviour must be explicitly defined for its use case.

### 3.117 Product Attribute and Variant Dimension

A **Product Attribute** is a typed property describing a Product Definition, Product Variant, packaging configuration, or another explicitly applicable product subject. A **Variant Dimension** is an attribute or governed combination of attributes whose values distinguish Product Variants for an applicable business purpose. Not every attribute is a Variant Dimension: descriptive, compliance, measurement, or informational differences must not create separate variants unless the applicable product policy says that the difference changes the separately managed item identity.



### 3.118 Price Record

A **Price Record** is an owner-domain record stating a monetary amount for a declared price purpose, an identified Product/Variant/Trade Packaging Configuration or other permitted subject, and an explicitly defined business/applicability scope and validity period. It must identify its owning domain, Price Type, amount, INR currency, applicable quantity basis and unit/packaging reference, tax basis where relevant, source/provenance, approval/status, and effective/recorded times. A Price Record is not automatically an accepted transaction price, tax determination, inventory valuation, or accounting value.

### 3.119 Price Type

A **Price Type** identifies the business meaning and intended use of a price, such as declared MRP, Manufacturer Suggested Retail Price / RRP, selling/list/retail/wholesale/dealer price, customer/contract/promotion price, supplier quotation/agreement/purchase reference price, or a governed cost/valuation reference. Each Price Type must define its owner domain, eligible subject levels, permitted scope, tax-basis behaviour, lifecycle, visibility, and applicable validation. Different Price Types must not be treated as interchangeable merely because they contain monetary amounts.

### 3.120 Price List

A **Price List** is a governed, named collection of Price Records and associated applicability conditions used for a declared commercial purpose, such as a sales channel, customer group, supplier relationship, contract, or business context. A Price List has an owning domain and business context, effective lifecycle, eligible consumers, and explicit rules for publication, sharing, inheritance, priority, and override. A Price List is not itself a Product catalogue, transaction document, or tax schedule.

### 3.121 Price Condition

A **Price Condition** is a governed qualification or adjustment associated with a Price Record or Price List, such as customer/supplier applicability, quantity break, channel, location, contract, date/time, promotion, discount, surcharge, or other permitted commercial condition. Conditions must state their scope, qualification logic, combination/exclusivity behaviour, priority, effective period, and authority. A Price Condition does not itself establish the legal GST treatment of a transaction.

### 3.122 Price Tax Basis

A **Price Tax Basis** states how a Price Record's amount is expressed in relation to applicable indirect taxes: tax-inclusive, tax-exclusive, or not stated/not applicable where legitimately permitted for that Price Type. It describes the representation of the amount; it does not declare tax applicability, tax classification, HSN/SAC, GST rate, tax liability, or entitlement to input tax credit. Those determinations remain with the authoritative Tax domain and applicable law.

### 3.123 Price Determination

**Price Determination** is the governed process by which the responsible domain resolves the applicable Price Record and Price Conditions for a specific subject, business context, counterparty, channel, quantity, unit/packaging, and effective time. It must produce a reproducible result, identify the selected records and rules, and report conflicts or missing/ambiguous data rather than silently guessing.

### 3.124 Price Snapshot

A **Price Snapshot** is the immutable price-related information captured by an accepted transaction or other authoritative domain event at the time it is accepted. It preserves the selected price and applicable conditions, relevant amounts, unit/quantity basis, discount/surcharge, tax basis, tax breakdown or tax reference as determined by the owning domains, and source/version references needed to explain the accepted result later. A later Price Record change must not rewrite a historical Price Snapshot.

### 3.125 Declared Retail Price

A **Declared Retail Price** is a price declaration associated with a Product or Trade Packaging Configuration, such as a legally applicable Maximum Retail Price (MRP), Manufacturer Suggested Retail Price, Recommended Retail Price, or other sourced declared/list reference. These declarations have different legal and commercial meanings. In particular, MRP must not be treated as an ordinary transaction Selling Price or as synonymous with RRP/MSRP.

### 3.126 HSN/SAC Code

An **HSN/SAC Code** is an official tax-classification code used to classify goods under the Harmonized System of Nomenclature (HSN) or services under the applicable Service Accounting Code (SAC) structure for GST/tax purposes. The Code Type (HSN or SAC), exact full code value, official description, source/authority, applicable tariff or classification version, and effective status must be explicit. The code is a tax-classification reference, not a Product Code, SKU, GTIN, barcode, Product Category, or GST Rate. CBMS stores the code as a string so significant characters and leading zeroes are preserved.

### 3.127 HSN/SAC Classification Assignment

An **HSN/SAC Classification Assignment** is the governed, effective-dated association of an HSN/SAC Code with the eligible supply subject to which that classification applies, ordinarily a Product Variant for goods or an eligible Service Offering/supply subject for services. It records the subject, code reference and version, applicable business/supply context where relevant, evidence/source, effective and recorded times, status, reason, and approval where required. The assignment is distinct from the Code Registry entry and from a GST Rate Applicability Rule.

### 3.128 GST Rate Applicability Rule

A **GST Rate Applicability Rule** is a versioned, legally sourced rule that defines the GST rate treatment applicable to a specified tariff/classification scope, goods or service description, and any associated statutory conditions, exclusions, exceptions, or effective period. It may define the relevant CGST, SGST/UTGST, IGST, Compensation Cess, or other legally applicable components and must preserve its statutory source and effective dates. It is not a permanent rate field on an HSN/SAC Code or Product Variant.

### 3.129 GST Tax Determination

A **GST Tax Determination** is the authorized domain decision for a specific supply/transaction context that resolves the applicable tax classification, rate rule, statutory conditions, taxable value, tax components, and resulting tax treatment using the facts and legal timing relevant to that supply. It is distinct from the HSN/SAC Code, the Code Assignment, the Rate Rule, the Price Record, and the Price Tax Basis.

### 3.130 Tax Determination Snapshot

A **Tax Determination Snapshot** is the immutable classification- and tax-related evidence captured by an accepted transaction. It preserves the full HSN/SAC code and assignment version where applicable, the selected GST Rate Applicability Rule and version, relevant statutory source/notification and effective dates, the determination context, taxable value, applicable component rates and tax amounts, and provenance. Later changes to codes, assignments, rate rules, or tax policies must not rewrite the accepted snapshot.


## 3A. How the CBMS relationship model must be read

CBMS must not be interpreted as one universal Parent–Child tree. It contains several distinct, overlapping relationship views. Each view answers a different question and must be modelled and evaluated independently.

| Relationship view | Question it answers | Example |
|---|---|---|
| **Platform/service-provider structure** | Who provides the CBMS service to this customer business, and under whose platform governance does that provider operate? | Main Portal → Sub-Portal → served Organization/Tenant; or Main Portal → directly served Organization/Tenant. |
| **Business structure** | Which entities are direct structural children of an Organization? | Organization → Distributor entities and/or Shop entities. Both are terminal structural entities. |
| **Identity relationship** | What legal person/entity is responsible, and how is each business or operating context professionally identified? | One Legal Identity may be associated with multiple distinct Professional Identities, such as five separately named Shops operating under one legal taxpayer. | 
| **Ownership relationship** | Who owns each independently owned business? | Owner ID → Ownership ID → ownership-bearing Business Identity; one Owner may be linked to several separate businesses. |
| **Business relationship** | Which independent businesses are associated for a specific commercial purpose? | Distributor ↔ Shop through the specific Distributor–Shop Mapping type. |
| **Business Available Authority Scope** | Which entities are eligible for a business-level authority to govern or make available for User assignment? | Eligibility is determined under explicit authority rules; neither structural placement nor Mapping automatically grants unrestricted scope. |
| **User Assigned Authority Scope** | Which of the business-available entities has been explicitly assigned to this User? | An Organization-level User may be assigned only Shop A and Shop C, not every Shop. |
| **Permission / Role** | Which actions may this User perform within the assigned entity scope? | A Shop Manager may update records only for Shop A. |

These views may refer to the same businesses or operational contexts, but they are not interchangeable. A relationship in one view does not create a relationship in another unless the applicable rule explicitly says so. Distributor–Shop Mapping is one specific Mapping type, not a universal definition or restriction on Mapping across CBMS. Other Mapping and Assignment types must be separately defined with their own endpoints, purpose, eligibility, authority, and lifecycle. Ownership Links are informational and do not determine Business Available Authority Scope, User Assigned Authority Scope, or User access. User Scope Mapping determines the specific entities or areas assigned to a User; business-level authority availability alone does not assign a User's scope. GST Registration Assignment is separately governed and is never inferred from Owner ID, Business Structure, service-provider association, or another Mapping. The Business Structure Hierarchy has its own strict valid-parent and valid-child constraints; it is not a freely rearrangeable universal tree.

### 3A.1 Conceptual illustration

```text
PLATFORM / SERVICE-PROVIDER VIEW

                         MAIN PORTAL
                    (global supreme authority)
                       /             \
             direct service       delegates service
                  /                   \
       ORGANIZATION / TENANT       SUB-PORTAL
                                      |
                          associated customer/business
                                  domain

BUSINESS STRUCTURE VIEW

                    ORGANIZATION A
                      /        \
              DISTRIBUTOR D1   SHOP S1
                   (terminal)  (terminal)

              DISTRIBUTOR D2   SHOP S2
                   (terminal)  (terminal)

Organization A may have multiple Distributors, multiple Shops, or both.
A Distributor and a Shop are direct structural children of the Organization.
Neither may have structural children under the currently approved model.

BUSINESS RELATIONSHIP / MAPPING VIEW

          DISTRIBUTOR D1  - - - - -  SHOP S1
          DISTRIBUTOR D2  - - - - -  SHOP S1

These are separately configured Distributor–Shop Business Mappings.
They do not change either entity's structural parent or ownership.

OWNERSHIP LINK VIEW (INDEPENDENT OF BUSINESS STRUCTURE AND MAPPING)

             separate Ownership Links/IDs
             |          |          |
       ORGANIZATION A  DISTRIBUTOR D1  SHOP S1
       Owner Set {A,B} Owner Set {B}   Owner Set {C,D}

Each Business Identity has its own independent Owner ID Set and explicit
Ownership Links/IDs. Owner Sets may be identical, partially overlapping,
or entirely different. Structural placement does not inherit Ownership,
and Ownership differences do not merge identities, data, or authority.

USER AUTHORIZATION VIEW

       BUSINESS AVAILABLE AUTHORITY SCOPE
                     |
          explicit User scope assignment
                     |
          USER ASSIGNED AUTHORITY SCOPE
                     |
             Role / Permissions
                     |
              Effective access

These are conceptual views, not a database schema or a universal
ownership hierarchy. They illustrate why service provision, ownership,
business structure, mapping, available authority scope, user scope
assignment, and action permission must remain separate.
```

### 3A.2 Non-inference rule

No one may infer any of the following solely from the existence of another relationship:

- Service Provider status does not imply ownership.
- Ownership does not automatically imply a User login, User Assigned Authority Scope, or unrestricted operational Permission.
- Business-structure membership does not imply that every User can perform every action or access every subordinate entity.
- A Distributor–Shop Mapping alone does not imply ownership or authority over the Shop. Ownership is informational and does not determine scope or authorization. This specific Mapping type does not define or restrict other Mapping or Assignment types across CBMS.
- An Ownership Link is informational and does not determine Business Available Authority Scope, User Assigned Authority Scope, or User access.
- A Sub-Portal's authority scope over associated businesses does not imply unrestricted record access for every Sub-Portal User.
- A business's Business Available Authority Scope does not itself define the User Assigned Authority Scope or action types available to a User.

## 4. Stable Core principles

The following principles are fundamental and must not be exposed as ordinary subordinate-business configuration options.

### 4.1 Absolute Main Portal supremacy

Main Portal is permanently supreme and is the ultimate authority over the entire CBMS Ecosystem. Its authority cannot be restricted, limited, overridden, revoked, or compromised by any subordinate entity for any reason. The single protected Main Portal Owner exercises supreme Super Administrator authority under §15.13; ordinary Main Portal Users remain independently bounded.

### 4.2 Authority flows only downward

All platform authority originates from Main Portal and flows downward. No subordinate entity may establish authority flowing upward. There is no peer-level authority between Sub-Portals, and no Sub-Portal may exercise authority over another Sub-Portal.

### 4.3 Ownership is independent of authority

Ownership and platform governance are separate. A business may be independently owned while remaining within the applicable authority scope and governance of Main Portal and its authorized service-provider chain. Ownership does not determine that scope.

### 4.4 Identity is independent of Service Provider

A business's persistent Business Identity does not change merely because its Service Provider changes. Service Provider migration is not an ownership transfer.

### 4.5 A relationship is not ownership

A Distribution Network association or Distributor–Shop mapping does not transfer ownership, merge identities, or grant unrestricted administrative or data access.

### 4.6 Scope is not permission

Business Authority Scope determines where authority may be assigned. User/Role Permissions determine which actions an individual User may perform. A User must satisfy both the applicable business scope and the required permission for an action to be authorized.

### 4.7 Business and Tenant isolation

Distinct independently owned businesses retain their own identities and data boundaries. Access between them must be explicitly authorized and must not be inferred from shared ownership, service provision, organizational association, or mapping.

### 4.8 Integrity and auditability

Business identity, ownership relationships, Mapping relationships, authority delegation, User Scope Mapping changes, permission changes, configuration changes, approvals, migration, archival, and all other relevant system activities must be captured in the comprehensive Audit Trail. Where an approved domain History exists, its domain-specific record must be maintained separately.

### 4.9 Strict Business Data Isolation

Business and Tenant data boundaries are immutable security constraints. No configuration, customization, extension, delegated authority, or override may merge independent business data contexts or weaken their isolation. Any permitted cross-business interaction must be explicit, purpose-limited, authorized, and auditable without changing the underlying ownership or isolation boundary.

### 4.10 Strict Business Structure Hierarchy and Structural Integrity

The permitted Business Structure Hierarchy is an immutable Stable Core business-structure constraint. The valid entity levels and parent–child placements must be preserved in every domain, logical, data, and technical design. The invalid arrangements defined in Section 3.25 must never be supported. No subordinate business, Service Provider, User, Role, workflow, configuration, customization, delegation, or override may invert, bypass, or weaken these structural rules.

### 4.11 Absolute prohibition on outbound URLs and links

CBMS must not send any URL, hyperlink, clickable link, URL-bearing button, or QR code that resolves to a URL to any person, through any channel, for any purpose. This includes account creation, invitation-like communication, verification, authentication, password establishment, password recovery, notifications, documents, and all future CBMS-generated communications. The prohibition is a non-overridable Stable Core and White-label rule. Required actions must be completed by the User inside the CBMS application after independently opening it; CBMS must use approved in-application verification methods rather than sending links.

---

## 5. Business entity and ownership model

### 5.1 Business and operating contexts

The following CBMS contexts must be capable of maintaining their applicable Legal Identity and Professional Identity dimensions independently of their platform or business role:

- Main Portal as the central platform/SaaS service-provider business.
- Each Sub-Portal as an independently operated service-provider business.
- Each Organization as an independent customer business.
- Each Distributor as a distribution business entity within an Organization's Business Structure.
- Each Shop as the unified retail business entity and terminal structural child of an Organization.

These contexts have different platform, service-provider, business, or operational roles. Their roles are not interchangeable. Identity dimensions must not be used to infer ownership, structural placement, service-provider relationships, or User authority.

### 5.2 Unified Shop entity and identity applicability

The Shop is one unified entity type, regardless of who owns it or which Legal Identity is applicable. A Shop is a direct structural child of exactly one Organization and is terminal in the currently approved Business Structure.

The following Legal Identity and Professional Identity applicability matrix is finalized:

| Entity | Legal Identity | Professional Identity |
|---|---|---|
| Main Portal | Required | Required |
| Sub-Portal | Required | Required |
| Organization | Required | Required |
| Distributor | Optional | Required |
| Shop | Optional | Required |

For Distributor and Shop, an optional Legal Identity must be explicitly associated and validated where applicable. It must not be inherited automatically from an Organization, Owner, Service Provider, or another entity. Every Distributor and Shop must have a Professional Identity. A Shop may maintain a distinct Professional Identity while being associated with a Legal Identity shared with another eligible business context, subject to verified facts and applicable law.

Ownership determines whose Distributor or Shop it is. Business Structure determines its permitted structural position. Legal Identity determines the relevant legal person/entity. Professional Identity determines how the business or operating context presents itself. These dimensions must not be conflated.

### 5.2.1 Mandatory Parent Organization

Every Distributor and every Shop must be assigned exactly one direct Parent Organization when it is created. Parent Organization is a mandatory structural relationship, not an optional mapping attribute. A Distributor or Shop must not be created without a Parent Organization or assigned to multiple Organizations.

The Parent Organization relationship identifies the entity's place in the Customer Business Structure. The Distributor's or Shop's independent Owner ID Set is recorded through separate Ownership Links and Ownership IDs. Structural placement does not determine or inherit Ownership, Legal Identity, Professional Identity, Business Relationships, authority availability, or individual User access. Authority availability and individual User access continue to be determined by Sections 7, 8, and 9.

A Distributor–Shop Mapping does not require either party to select, disclose, or know the other party's Parent Organization. Each party's Parent Organization remains part of its own structural and authorized administration context; it is not a mapping credential, mapping prerequisite, or information that must be exposed to the other mapping party.

### 5.3 Ownership Links and ownership identity

1. Each independent Business Identity may have explicit Ownership Links to its Owners. Ordinary Business Entity creation, activation, login and business operations must not require an Owner Master record, a recorded Owner Set or Ownership Links. A missing Owner Set means ownership information is not yet recorded, not that the business has no legal owner. Authorized Main Portal may establish it independently after creation; when establishing or changing a recorded set, require at least one valid Owner and valid unique links. Preserve the separately approved one-time protected Main Portal installation requirements under Group 04 INS; they do not impose an ordinary provisioning prerequisite.
2. Each Owner is identified by an Owner ID. Each individual Owner-to-Business relationship is identified by a distinct Ownership ID.
3. One Owner ID may be linked to multiple independent Business Identities. A Business Identity may be linked to multiple Owner IDs.
4. Owner ID identifies the Owner; Ownership ID identifies the particular Ownership Link; Business Identity identifies the independent business. These identifiers and concepts are not interchangeable.
5. In this CBMS model, ownership records identify who owns or holds ownership rights in a business for informational registry purposes. They do not represent or calculate equity, financial shares, percentages, investment, profit entitlement, or economic interest, and they do not determine authority scope.
6. Owner identity and ownership are separate from User accounts, authentication credentials, Roles, Permissions, and operational assignments. An Owner does not automatically become a User, and an Owner's User account does not automatically receive access to every business linked to that Owner.
7. Separate businesses linked to the same Owner ID remain separate Business Identities and separate data contexts.
8. A Distributor does not own a Shop merely because the Shop is in its Distribution Network or mapped to it.
9. An Organization's association with a Distributor does not itself change the Distributor's ownership or the ownership of any Shop associated with that Distributor.
10. Shops are direct structural children of an Organization. Each Shop retains its own independent Owner ID Set, its own Ownership Links and Ownership IDs when recorded; the same independent Ownership rule applies to every Distributor under that Organization.
11. Ownership Links are informational and are not eligibility inputs for Business Available Authority Scope, User Assigned Authority Scope, Authentication, Authorization, Permission Evaluation, Delegation, or Approval Eligibility.
12. Ownership Information Correction and Ownership Change are distinct operations. Legitimate correction concerning the same Owner preserves the Owner ID and its Ownership Links; one Owner must never be overwritten to substitute a different Owner.
13. Ownership Change is one unified atomic conceptual operation that may add, remove, replace, or change the complete Owner Set of only the intended Business Entity. Unchanged Ownership Links must not be unnecessarily recreated, and another business's Ownership must not change automatically.
14. Owner Master and Ownership Link write operations are exclusively available to authorized Main Portal Users with the applicable Permission and central Authorization, through the existing Configurable Approval Architecture. This is a backend-enforced, non-overridable Stable Core boundary: the write authority cannot be delegated, inherited, configured, or overridden at subordinate levels.
15. Sub-Portals have governed read-only access to permitted Ownership Information within authorized Service Provider Scope. An Organization's authorized principal Administrator has consolidated read-only access for its Customer Business Structure; Distributor and Shop have governed read-only access to their own permitted Ownership Information. All read access remains subject to Permission, Scope, and field-level disclosure restrictions; common ownership must not expose unrelated relationships or sensitive Owner Information.
16. Ownership has no independent operational Status or Lifecycle. Authorized Main Portal Users may update Ownership Information regardless of Business Entity Status. Ownership Change does not reactivate a business, bypass lifecycle restrictions, or alter operational status.
17. Ownership History preserves actual Ownership Changes and corrections separately from the comprehensive Audit Trail. Historical records must not be silently rewritten or destructively removed.

### 5.3.1 Ownership and Business Structure independence

Organization, Distributor, and Shop remain separate Business Identities. Distributor and Shop remain direct structural children of exactly one Organization, but each has its own independent Owner ID Set. Different or unrecorded Owner Sets among structural entities are valid and do not restrict creation, activation, login, Service Provider Migration, Authorization, commercial readiness or independent business operations. Required legal/statutory identity validation remains separately governed; do not fabricate registry data or use its absence as a proxy for legal eligibility.

Main Portal and Sub-Portal use the same independent informational Ownership concept. Their Ownership Information may be updated by authorized Main Portal Users; no installation-only or immutable Ownership restriction is imposed. Ownership Change does not alter Platform Authority, Service Provider Relationships, Administrator Accounts, Authority Scope, or Permissions.

Business lifecycle and Ownership are independent. For example, if an Active Business Entity owned by A becomes Suspended, an authorized Main Portal User may change its Ownership to B while it remains Suspended; later reactivation restores only the entity's operational state and must leave Owner B current. Suspension, Deactivation, Closure, Reactivation, Restoration, and Rollback must not automatically change current Ownership. A Lifecycle Operation Snapshot may preserve historical pre-operation Ownership information for audit and exact historical context, but it must never overwrite a later authorized Ownership Change during restoration.

### 5.4 Organization Network Configurations

An Organization may operate in one of three configurations:

| Organization Network Configuration | Distributor entities | Shop entities |
|---|---:|---:|
| **Distribution Network** | One or more | None required by this configuration |
| **Retail Network** | None required by this configuration | One or more |
| **Hybrid Network** | One or more | One or more |

These configurations describe the Organization's operating arrangement. They do not create different Organization, Distributor, or Shop entity types, and they do not determine Ownership, Legal Identity, Professional Identity, Service Provider, or User Authority.

- **Distribution Network** describes the Organization's distribution arrangement through its Distributor entities.
- **Retail Network** describes the Organization's retail arrangement through its Shop entities.
- **Hybrid Network** describes an Organization operating through both Distributor and Shop entities.

A Distributor remains an individual entity; Distribution Network describes the collective distribution arrangement. A Shop remains an individual entity; Retail Network describes the collective retail arrangement. Distributor and Shop are both direct structural children of the Organization and are both terminal structural entities.

Organization-first provisioning is mandatory: the exact valid Parent Organization must already exist before either child is created and remain its established Parent from creation, subject to the approved structural rules. Organization creation does not require or automatically create a Distributor or Shop. An Organization with no children yet has no realized network arrangement; this is not a fourth Network Configuration, separate initialization model, additional lifecycle state or persisted network/setup flag. The three approved network descriptions above retain their meanings. See §15.16 OIP.R011,R013.

## 6. Service-provider architecture

### 6.1 Main Portal as primary service provider and ecosystem authority

Main Portal is the central platform authority and primary SaaS service provider. It may provide CBMS services directly to Organizations/Tenants and governs all Sub-Portals and subordinate businesses in the ecosystem.

### 6.2 Sub-Portal as an independent service-provider business

A Sub-Portal is independently owned and operated. It may provide CBMS services to its permitted customer Organizations/Tenants under its own service-provider identity and branding, within the scope delegated by Main Portal.

A Sub-Portal:

- Is a separate business and may have its own owner.
- May manage its permitted customer-service operations.
- May use its approved white-label identity and branding.
- Must comply with Main Portal's mandatory platform policies.
- Cannot enlarge, restrict, override, or transfer its own platform authority beyond what Main Portal permits.
- Has no authority over another Sub-Portal.

### 6.3 Customer's Primary Service Provider

An Organization/Tenant receives its CBMS service through Main Portal directly or through an authorized Sub-Portal. At a given time, the customer service context has one Primary Service Provider responsible for making the service available through the CBMS service-provider structure.

### 6.4 Service provision does not confer ownership

A Service Provider does not become the owner of the Organization, Distributor, Shop, or their business data merely by providing CBMS software services. Service-provider status is not an ownership relationship.

### 6.5 Service-provider migration

A customer business may migrate between eligible Service Provider contexts, including Main Portal Direct, under Main Portal governance. The structural change is the service-provider relationship; commercial continuity, authority revalidation, capacity and financial effects are governed independently by §14.10-A and §16. Different Owner ID Sets, Common Ownership, or independent Ownership among structural entities must not block an otherwise valid migration, and migration must not automatically change Ownership Records. It does not change the customer's Business Identity, ownership, data rights, or internal business structure.


### 6.6 Domain Name and Entity-specific White Label Governance

CBMS uses a shared, centrally governed hostname and White Label capability. The official CBMS product domain is `cbmsys.in`; canonical platform entry remains independently available to eligible accounts. A hostname is a presentation and entry-context boundary, not an authentication credential, authorization grant, ownership relationship or tenant identity.

An eligible Sub-Portal may optionally use its own verified external apex hostname or exact subdomain as its branded SaaS service-provider entry point. An eligible Organization may independently use its own verified external apex hostname or exact subdomain for its Customer Account Context and eligible internal operations. An Organization does not become a Service Provider. Distribution Units and Shops have no independent Custom Hostname or Account Context; their Professional Identity and explicitly eligible presentation remain distinct. Each eligible entity may have one active Custom Hostname; a single non-serving candidate is permitted only for controlled replacement under the authoritative lifecycle. No wildcard, additional alias, domain registrar service or managed customer subdomain issuance is authorized by this decision.

One central registry enforces exact normalized hostname uniqueness, control proof, routing/TLS verification, fail-closed activation, health/requalification, suspension, replacement, release and historical integrity. Main Portal governs platform namespaces, security bounds and operational policy. Sub-Portals and Organizations manage only their own eligible mappings and brand profiles under explicit applicable authority. A Service Provider relationship does not confer Customer Domain or Brand Profile administration authority. Provider and Customer Subscription Entitlements remain separate; `domain.custom` and `branding.custom` are independently evaluated supported Feature entitlements under §14. No plan, price, free grant or independent Business Unit subscription is created by this definition.

Resolve exact registered active host and owning context server-side. Preserve the separate Provider/Customer Account Bindings, central Authentication, Authorization, Scope, Direct Deny, Delegation, Clearance, Approval, current Entitlement and Data Isolation. Web sessions are bound to the exact hostname and its current generation; unknown, stale or suspended mappings fail closed without fallback to an unrelated business. Custom host failure does not itself delete or terminate business data, accounts or subscriptions. Service Provider migration retains the Organization-owned mapping and brand identity subject to current eligibility and verified control; the former Provider loses customer-entry applicability at the migration boundary. No change to Desktop/Mobile activation or authentication is implied.

White Label selection is automatic for the exact active hostname. The owning Professional Identity supplies the baseline display name; authorized advanced branding requires its distinct entitlement and registered presentation capabilities. No arbitrary executable assets, cross-entity brand selection, legal misrepresentation or new permission grant is permitted. Existing English-only UI, permanent English communication default/preference, mandatory truthful disclosures and §4.11 outbound No-URL/No-Link rule remain unchanged.

The detailed authoritative rules, lifecycle and operation matrices, configuration registry requirements, implementation contracts and acceptance scenarios are defined in [CBMS Domain Name and White Label Governance](CBMS-Domain-and-White-Label-Governance.md). The supplement specializes this Master decision and must not contradict other approved Stable Core rules. Development and runtime acceptance remain separate from approval of this concept.

### 6.7 Support, Service Desk and Strict White Label Governance

Support is a mandatory Foundation platform capability governed by [Group 15](../Group-15/15-Support-Service-Desk-and-Ticket-Management.md). Use one common Support domain and independently governed service desks; this is not the excluded Service Centre Management business module. A customer's current Primary Service Provider remains its sole ordinary support identity and responsible desk, including eligible Organization, Distributor and Shop requests. Main Portal directly serves its own customers and handles Provider requests and independently authorized upstream assistance; customer tickets and internal work requests remain separate. No unrestricted customer data access, account recovery, peer-provider routing or new authority follows from support. Confidential complaints and security concerns use a restricted independent review behind the same branded interface, with a truthful purpose-bound communication mandate. No unauthorized platform/peer identity leakage, cross-brand fallback or ordinary indirect-customer canonical support redirect. Existing canonical entry, lawful attribution and independent identity/host security remain unchanged. Basic Support is core with restricted purpose eligibility; Premium Support only through approved Group 11 feature/service entitlements. Migration preserves ticket identity, customer-visible history, SLA evidence and responsibility intervals; former-provider live access ends at cutover. Group 15 owns detailed lifecycle, scope, communication, SLA, data protection, configuration and acceptance rules.

---

## 6A. Platform-wide Services Architecture

### 6A.1 Purpose and architectural position

**Platform-wide Services** is a distinct Architecture Layer and Capability Group within the CBMS architecture. It provides shared, governed capabilities that may be used by multiple business-management modules, service-provider contexts, tenants, and business contexts without transferring ownership of their domain responsibilities to the shared service layer.

The layer exists to prevent every Business Module or portal context from independently rebuilding common capabilities, while preserving clear domain ownership, authority, data boundaries, and service contracts. It is a logical architecture classification. It does not prescribe a deployment topology, programming language, framework, database, vendor, process boundary, microservice count, or separate application.

Platform-wide Services must follow the architecture-wide design doctrine in Section 2.6 and the Stable Core constraints in Sections 4 and 18. Their shared nature must never be used to create a universal data-access privilege or bypass a business domain's authorization rules.

### 6A.2 Approved Service Scopes

Every Platform-wide Service must declare the scope or scopes in which it is available and applicable. The four approved Service Scopes are:

1. **Ecosystem-wide:** A service capability governed centrally for use across the CBMS Ecosystem. Main Portal retains supreme governance. Ecosystem-wide availability does not mean every Sub-Portal, Tenant, Business, User, or process has unrestricted access to every service operation or data set.
2. **Service Provider-scoped:** A service capability operating within the authorized context of Main Portal or a particular Sub-Portal as a Service Provider. One Sub-Portal's service-provider context must not expose another Sub-Portal's private operational data or authority.
3. **Tenant-scoped:** A service capability operating within a particular Organization's Tenant context. Tenant-scoped operation must preserve strict Tenant and Business Data Isolation.
4. **Business-context-scoped:** A service capability operating for a specifically identified Business Entity, business unit, location, relationship, or other authorized business-operating context within the applicable Tenant or Service Provider authority. Its exact eligible context must be explicit.

A Service Scope classifies where a service is governed, made available, or applied. It is not a Business Authority Scope, User Assigned Authority Scope, Role, Permission, Ownership Link, Service Provider relationship, Tenant identity, or Business Relationship. A Service Scope never grants access by itself.

A service may support more than one of the four scopes where its responsibility genuinely requires it. Each supported scope and its boundary must be stated explicitly; a broad scope must not be inferred merely because a service is shared. Where one service supports multiple scopes, data, configuration, policy, credentials, events, and operational actions must remain separated according to their respective contexts.

### 6A.3 Approved Service Category Groups and Categories

Platform-wide Services are organized into three approved groups and fifteen approved categories. The groups classify the broad architectural responsibility; the categories classify related service responsibilities. The category taxonomy is:

#### Group A — Platform Foundation Services

**A1. Identity & Authentication Services**

Shared capabilities for identity lifecycle coordination and authentication, including credential and password management, OTP, MFA, authenticator lifecycle, session and device management, account recovery, and authentication-provider integration.

Identity represents the relevant person, account, or system principal. Authentication establishes or verifies that principal's claimed identity. This category does not determine what the authenticated principal may access or do; that is governed by Authorization & Policy Evaluation and the applicable CBMS authorization model. It must preserve the distinct User Account, User–Business Association, Credential/Authenticator Lifecycle, and Service Provider/Customer identity boundaries already established in this Master.

**A2. Authorization & Policy Evaluation Services**

Shared capabilities for evaluating whether a requested action is permitted under the applicable CBMS authority, scope, permission, policy, relationship, and control conditions. Responsibilities may include permission-decision evaluation, role-based and User-specific permission evaluation, Business Available Authority Scope and User Assigned Authority Scope checks, Delegated Authority constraints, policy-decision evaluation, and recording authorization decision context for the comprehensive Audit Trail.

This category is an evaluation capability, not a new owner or source of truth for the underlying business rules and assignments. It must consume and respect the authoritative CBMS concepts and records defined in Sections 4, 7, 8, 9, 10, and 11. It must not redefine, merge, replace, or silently administer Business Authority Scope, User Scope Mapping, Roles, Permissions, Delegated Authority, Approval Workflow, Ownership, or Business Relationships. It must not infer authority from ownership, hierarchy, service-provider association, Mapping, authentication success, or service availability.

Authorization evaluation must enforce all applicable conditions together. A successful decision for one action, entity, purpose, or context must not be reused as a broader grant for another. A denial or missing required condition must fail closed. Main Portal's supreme authority, downward-only delegation, Stable Core constraints, and strict Business/Tenant Data Isolation take precedence over subordinate policies.

**A3. Security & Trust Services**

Shared security and trust capabilities, including cryptographic key management, secrets management, encryption support, certificate and trust-material lifecycle, secure token validation, security policy enforcement, abuse and attack protection, rate-limiting infrastructure, security risk signals, and security-incident support.

This category provides cross-cutting security controls and trust infrastructure. It does not replace Identity & Authentication, does not decide business action Permissions, and does not become an alternative authorization authority. Identity proof, authentication, authorization, security enforcement, and audit recording remain distinct responsibilities that cooperate through explicit contracts.

Security controls must protect every supported Service Scope and must not weaken tenant boundaries or allow a lower authority to override Main Portal's mandatory security policies. Security telemetry and operational signals do not replace the comprehensive Audit Trail.

**A4. Configuration & Policy Management Services**

Shared capabilities for configuration and policy definition and resolution, including configuration registry/schema, defaults, inheritance resolution, authorized overrides, policy versioning, effective dates, validation, and configuration-change history.

This category must implement, not replace or weaken, the configuration governance already approved in Section 10. Defaults and inheritance flow downward; overrides require explicit authority and permission; system-defined bounds and Stable Core constraints remain non-overridable. Configuration availability does not itself grant permission to change a setting. Configuration and policy applicability must be explicit for the relevant Service Scope and business context.

#### Group B — Shared Functional Services

**B1. Communication & Notification Services**

Shared capabilities for human-facing communication and notification. Communication responsibilities include message delivery through approved channels such as email, SMS, and WhatsApp; delivery-provider management and failover; delivery status; retries and failure handling. Notification responsibilities include determining what notification is required, routing it to the intended recipient/channel, applying notification preferences, and managing notification templates and language variants.

Each Business Entity independently configures action/event notifications, enable/disable, recipients (authorized users or roles) and supported channels within its authorized jurisdiction. Ordinary security notifications are configurable too; disabling significant configurable notifications requires a clear warning and explicit confirmation with audit, not an imposed mandatory ordinary notification. Independently required protected-purpose communications, including the required post-success Administrative Recovery and Designated Administrator Recovery security communication under Group 12 §10.3 and Group 05, are not ordinary optional notifications. Record the required event, audit and communication intent; attempt delivery if otherwise eligible, without bypassing independent security, consent, channel or endpoint constraints. A failed or unavailable notice does not automatically reverse valid completed recovery. Notification does not confer access or review authority. Authentication proofs (OTP/MFA) and credential establishment/delivery are not optional notifications. Notification determines and coordinates the intended communication; Communication handles delivery. These are related but distinguishable responsibilities and must not be conflated. All CBMS-generated outbound communication remains subject to the absolute, non-overridable prohibition on sending URLs, hyperlinks, URL-bearing buttons, or URL-resolving QR codes for any purpose or through any channel (Section 4.11 and Section 19). Provider capability or customer configuration cannot override this rule.

**B2. File, Document & Storage Services**

Shared capabilities for file and document handling, including upload/download coordination, attachments, metadata, versioning, file validation, malware scanning, access-controlled retrieval, document lifecycle support, provider-neutral object-storage abstraction, archival integration, and retention/preservation support.

Operational file handling, business document management, object-storage infrastructure, and long-term archival are related but distinct responsibilities. This category must respect the provider-neutral Object Storage Abstraction and archival requirements in Section 17, as well as the separate retention and access requirements for Domain History and Audit Trail in Section 17A. File or storage availability does not itself authorize access to the stored content.

**B3. Workflow & Approval Services**

Shared capabilities for defining and executing workflows, including approval routing, single/multiple/sequential/parallel/conditional approval patterns, escalation, delegated approval handling, workflow versioning, and execution history.

The distinction between approval governance and workflow execution is mandatory. Section 11 defines whether approval is required, eligible approvers, and the approval pattern permitted for a business action. This category provides the shared execution capability for those rules; it must not independently invent approval requirements or eligible approvers. Approval never grants the initiating User the action Permission that the User otherwise lacks. Workflow execution must preserve the applicable User Scope, Permission, Delegated Authority, Main Portal governance, and Audit Trail requirements.

**B4. Integration & API Services**

Shared capabilities for controlled interaction with external systems and consumers, including API lifecycle and versioning, API access controls, external-provider connectors, integration registry, webhook configuration and delivery, interface validation, rate limits, and integration monitoring.

This category governs the shared integration boundary and interface capabilities. Business rules, domain validation, and authoritative business records remain owned by the relevant Business Module or domain. An API or integration credential does not itself grant business authority; each operation must be authorized in its actual business, Tenant, Service Provider, and User/system-principal context.

The absolute no-URL rule in Sections 4.11 and 19 applies to CBMS-generated outbound communications to people. This section does not create a new decision that prohibits URLs as technical endpoint addresses or payload fields in system-to-system API/webhook contracts; such interfaces remain subject to security, authorization, privacy, and integration governance. Human-facing communication must never use this distinction as a route to send a prohibited URL or link.

**B5. Event & Messaging Services**

Shared capabilities for internal and platform event distribution and asynchronous messaging, including event publication and subscription, routing, queues, delivery coordination, retries, dead-letter handling, event schema definition and versioning, and support for idempotent processing.

This category enables decoupled communication between authorized capabilities and Business Modules through explicit event/message contracts. It is distinct from B1 Communication & Notification Services, which handles human-facing communications, and B4 Integration & API Services, which handles external/system interface boundaries. An event may trigger a notification or an external integration, but the event-distribution responsibility remains distinct from those downstream responsibilities.

An event or message is not, by itself, an authorization grant, approval, command acceptance, or proof that a business transaction has completed. Producers and consumers must enforce the applicable authorization, Service Scope, Tenant/Business Data Isolation, purpose limitation, and data-minimization rules. Events must not expose one Tenant's or Business's data to another context merely because a consumer is subscribed to a shared channel. Subscription eligibility and access to event payloads must be explicitly authorized. Event contracts must identify their meaning, producer, permitted consumers, versioning expectations, and relevant context sufficiently to prevent ambiguous interpretation.

Event delivery and processing must tolerate retries and duplicate delivery where applicable; consumers must not assume that a message is delivered exactly once. Idempotent handling and explicit failure/recovery behaviour are required where repeated processing could cause duplicate or inconsistent business effects. A successful publication or delivery does not replace the authoritative transaction record or its domain lifecycle.

The event/messaging infrastructure is not the Audit Trail. It must not merge with, replace, or become the retention source of truth for Domain History or Audit Trail. Relevant events and actions must still be recorded in the appropriate Domain History and/or comprehensive Audit Trail under Section 17A, independently of message delivery, queue retention, or dead-letter handling.

**B6. Localization & Reference Data Services**

Shared capabilities for language and locale support, translation, IST-based date/time handling, date/number formatting, INR currency metadata, units of measure, Indian State/UT/District and other regional references, Indian address formats, and other approved common reference data. These capabilities must operate only within the India-only product scope and the fixed INR-only and IST-only boundaries in Section 6B.

Generic Reference Data must remain distinct from a Business's own Master Data. For example, a shared country or unit-of-measure reference does not become a customer's Organization-specific Product Category, Price List, Customer, Supplier, or other Business Master Data. Reference data access and permitted overrides must follow Main Portal governance and the applicable business context.

**B7. Search, Reporting & Analytics Infrastructure**

Shared infrastructure capabilities for search, indexing, query processing, report generation, export processing, analytics, aggregation, and scheduled report execution.

This category provides common infrastructure and shared execution capabilities; it does not take ownership of the business meaning, definitions, calculations, or authoritative records of a domain report. A report whose business meaning belongs to Accounting remains governed by the Accounting domain; Inventory, HR, and other domain reports remain governed by their respective domains. Search, reporting, analytics, and export results must enforce the same Data Isolation, Service Scope, User Assigned Authority Scope, Permissions, purpose limitation, and Audit Trail requirements as direct access to the underlying data.

#### Group C — Platform Operations & Governance Services

**C1. Audit & History Infrastructure**

Shared infrastructure capabilities supporting Domain History and the comprehensive Audit Trail, including event capture pipelines, integrity protection, access-control enforcement, retrieval, export, retention, archival, and integrity verification.

This category must preserve the mandatory separation in Section 17A. Domain-specific History and the comprehensive Audit Trail are separate record categories with different purposes, contents, permissions, and retention rules. They must never be merged into one record set, one undifferentiated log, or one permission domain. Shared infrastructure does not mean shared records or shared authorization. Audit & History Infrastructure does not redefine which business events belong in a particular Domain History or which system events must be recorded in the Audit Trail.

**C2. Observability & Monitoring Services**

Shared operational capabilities for logs, metrics, distributed traces, service health, performance/error/availability monitoring, operational alerting, and diagnostic context.

Observability is for operating, diagnosing, and improving service reliability. It is not Domain History and is not the comprehensive Audit Trail. An operational signal such as an API error, latency spike, or service outage may be relevant to operations without being a business-history event; a security-sensitive or business-significant action must still be recorded in the Audit Trail where required. Operational logs and traces must not be treated as a substitute for the governed audit record, and access to them must respect sensitive-data and Tenant boundaries.

**C3. Background Processing & Scheduling Services**

Shared capabilities for asynchronous/background jobs and scheduled or recurring work, including job dispatch and execution coordination, retry and failure handling, priorities, workload control, idempotent job support, and long-running task coordination.

Examples include scheduled report generation, bulk notification delivery, exports, archival tasks, and reconciliation. This category provides execution and scheduling infrastructure; the business meaning, authorization, and final state changes remain owned by the relevant domain. Background execution must retain the initiating or system principal, applicable business context, authorization basis, and required Audit Trail context. A scheduled job does not acquire broader authority merely because it runs without an interactive User.

**C4. Platform Administration & Operational Management Services**

Shared capabilities supporting administration and operation of the CBMS platform and its service-provider ecosystem, including platform service registry, service lifecycle administration, Service Provider administration support, operational configuration, the Group 15 common Support and Service Desk capability, capacity/resource management, backup and disaster-recovery coordination, maintenance, and operational readiness.

Main Portal retains supreme ecosystem governance and control. A Sub-Portal may administer only the service-provider and operational matters delegated to it by Main Portal. Tenant or Business administrators may manage only matters explicitly delegated to their scope. This category does not grant any administrative actor broader authority, cross-Sub-Portal access, or customer-business ownership. Backup and disaster-recovery coordination must preserve Data Isolation, identity and ownership integrity, and the separate retention obligations for business data, Domain History, and Audit Trail.

### 6A.4 Category, Service, and Capability levels

The approved conceptual hierarchy has three distinct levels:

- **Category:** A governed functional grouping of related Platform-wide Service responsibilities.
- **Service:** A defined responsibility or cohesive service offering within a Category, with an explicit purpose, scope, consumers, inputs/outputs, ownership, policy boundaries, and service contract.
- **Capability:** A specific function or operation that a Service makes available to its authorized consumers.

For example, within B1 Communication & Notification Services, Communication Services may include Email Delivery, SMS Delivery, and WhatsApp Delivery; Notification Services may include Notification Routing, Notification Preference Management, and Notification Template Management. These examples illustrate the hierarchy and do not require a separate deployment component for each item.

The three levels are conceptual architecture and governance distinctions. They do not mean that every Category, Service, or Capability must be implemented as a separate microservice, application, process, database, vendor product, or independently deployed unit. Technical decomposition must be decided separately when implementation architecture is authorized.

Each Service and Capability must remain within its Category's approved responsibility and must identify any dependency on other services. A capability must not be duplicated under another Category in a way that creates conflicting ownership or competing sources of truth. Where responsibilities cooperate, their contracts and decision ownership must remain explicit.

### 6A.5 Cross-category responsibility and boundary rules

1. **Identity, authentication, authorization, and security are distinct.** Identity identifies the principal; authentication verifies the principal; authorization evaluates whether the principal may perform a specific action in a specific context; Security & Trust provides cross-cutting protective controls. One responsibility must not silently absorb or replace another.
2. **Authorization evaluates approved CBMS rules; it does not create them.** The existing Business Authority Scope, User Assigned Authority Scope, User Scope Mapping, Roles, Permissions, Delegated Authority, approval requirements, and Main Portal governance remain authoritative in their respective domains.
3. **Approval is not authorization.** Workflow & Approval executes an approved approval requirement. Approval does not supply missing action Permission, User scope, business authority, or Stable Core eligibility.
4. **Notification, delivery, events, and integrations are distinct.** Notification determines what should be communicated to a person; Communication delivers it; Event & Messaging distributes internal/platform events; Integration & API provides external/system interfaces.
5. **Domain ownership remains with the relevant Business Module.** Shared services provide common capabilities and contracts. They do not take ownership of Accounting, Inventory, HR, POS, or other module-specific business rules or authoritative records merely because they process or transport related data.
6. **Audit, History, and Observability remain distinct.** Audit & History Infrastructure supports the separately governed Domain History and Audit Trail records. Observability & Monitoring supports operational diagnosis. Neither operational logs nor event queues replace the Audit Trail.
7. **Shared infrastructure never means shared business access.** Every service operation, event, message, search result, report, export, file retrieval, and background job must preserve the relevant Service Scope, valid business context, authorization decision, purpose limitation, and strict Data Isolation.
8. **No authority by technical connectivity.** A service registration, API key, integration connection, event subscription, queue membership, file identifier, or successful authentication does not itself create Business Authority Scope, User Assigned Authority Scope, a Role, Permission, Ownership Link, or Business Relationship.
9. **Main Portal governance remains supreme.** Sub-Portals and customer businesses may configure or operate only the services and settings within their expressly delegated authority. No Platform-wide Service may enable upward authority, peer Sub-Portal control, or a lower-level override of Stable Core rules.
10. **No assumed category expansion.** A capability that appears useful does not automatically create a new Category or alter the approved taxonomy. A new Category or a material change to a Category's responsibility requires explicit project-owner approval and an update to this Master.

### 6A.6 Applicability and design obligations

Every proposed Platform-wide Service, Service, and Capability must define, as applicable:

- Its business purpose and responsibility boundary.
- Its Category and any dependent Categories/Services.
- Its supported Service Scope(s) and eligible contexts.
- Its provider/operational ownership and Main Portal governance boundary.
- Its authorized producers, consumers, Users, and system principals.
- The business data and metadata it may process, and the data it must not expose.
- Its authorization, approval, and security requirements.
- Its configuration, inheritance, customization, and permitted override rules.
- Its applicability to business types, entities, modules, locations, and operating conditions.
- Its failure, retry, recovery, continuity, retention, and audit requirements where relevant.
- Its service contract, versioning, and compatibility expectations where relevant.

These are architecture-definition obligations, not an approval of a specific technical implementation. The detailed design of any individual service remains subject to the relevant domain decisions and explicit project authorization.

Hostname routing, domain verification/TLS orchestration and White Label presentation are governed platform-wide capabilities under §6.6 and the [Domain and White Label supplement](CBMS-Domain-and-White-Label-Governance.md). Reuse the common Configuration, Security, API, File/Object Storage, Event and Audit services with exact applicability; no parallel identity, entitlement or authorization engine is authorized.

### 6A.7 Communication provider configuration

Apply [Group 12 §8](../Groups-01-14/12-Notification-and-Communication-Architecture.md#8-decision-1207--provider-management-routing-and-failover) for independent Provider Definition, Provider Connection, Sender Identity, External Registration and Route, each with Draft, Active, Inactive and Archived (terminal) lifecycle. Registration, current qualified external rights, state, credentials, health, sender authority, brand, purpose, recipient, consent and commercial eligibility remain independent. No automatic dependent activation, replacement, cross-brand fallback or state change from outage. Ordinary automatic external retry, failover and fallback default Disabled; existing protected-purpose rules remain separate. Unknown outcomes require reconciliation before any new dispatch. Actual provider acceptance is not delivered; retain exact evidence and independent commercial accounting. First-installation protected-purpose configuration uses only the bounded console authority in §15.11.9.

## 6B. Global Business Settings

### 6B.1 Purpose and architectural position

**Global Business Settings** provides common, governed Indian business-context defaults, preferences, and reference settings across CBMS. It is a shared configuration responsibility governed by Section 6A (Platform-wide Services), Section 10 (Configuration governance), the Stable Core principles, and Business Module responsibility boundaries.

It provides shared defaults and reference conventions. It does not own Accounting, Tax/GST, Inventory, Human Resource Management and Payroll Management, Finance/Payment, POS, or other domain-specific rules, calculations, statutory determinations, or authoritative business records.

### 6B.2 India-only product and regional scope

CBMS is designed exclusively for businesses operating in the Indian business and regional context. The approved product scope is India-only; CBMS is not a multi-country or international business platform.

The fixed platform-wide boundaries are:

1. **Country and business market:** India.
2. **Platform default language:** English.
3. **Communication and presentation language:** The application UI is English-only. English permanently remains the Default and Preferred Communication Language. No User or entity may configure an alternative default, preferred, or recipient language. Explicitly configured and approved non-English communication-template variants remain supported only for specific eligible purposes; they do not change the permanent English default or preference. Automatic translation and unapproved language fallback are prohibited.
4. **Currency:** Indian Rupee (INR) only, represented by ₹. No selectable foreign currencies or multi-currency business operation.
5. **Time zone:** Indian Standard Time (IST), using Asia/Kolkata, is the sole platform time zone. No multi-time-zone operation or user-selectable time zones.
6. **Number presentation:** Indian number grouping, including thousand, lakh, and crore conventions where applicable.
7. **Measurement baseline:** Metric conventions, with additional India-relevant business units supported where required by legitimate business contexts.
8. **Regional references and addresses:** Indian address conventions and Indian administrative references, including States, Union Territories, Districts, PIN Codes, and other relevant India-specific reference data.

No multi-country, multi-currency, multi-time-zone, or international-localization framework is part of the approved product scope. A future change requires explicit project-owner approval and a corresponding Master update; extensibility does not imply such approval.

### 6B.3 Approved Global Business Settings domains

Global Business Settings contains the following six approved setting domains. These are responsibility groupings, not a requirement for six separate applications, services, databases, or deployment units.

#### A. Language and Regional Language Settings

This domain governs the permanent English-only application UI and the permanent English Default and Preferred Communication Language. It does not provide User or entity language preferences or configurable alternative defaults. Explicitly configured and approved non-English communication-template variants may be selected for eligible specific purposes under Group 12; they do not change English priority. Automatic translation and unapproved fallback are prohibited. Authoritative business records, statutory names, and source-language content remain unchanged.

#### B. Date, Time, and Calendar Settings

This domain governs IST / Asia/Kolkata as the sole time-zone reference; permitted date display formats; 12-hour or 24-hour time display; week-start convention; Gregorian as the core System Calendar; general business-calendar and working-day defaults; and Indian public, festival, and State/UT-specific holiday references where maintained and enabled.

Approved Main Portal starting presentation defaults are `DD/MM/YYYY`, 12-hour time with AM/PM, and Monday as first day of week. These are configurable display defaults within the supported applicability and allowed-value contract, not changes to stored timestamps or legal dates. There is no configurable time zone at platform, Service Provider, Tenant, Business, or User level. Display preferences do not alter authoritative timestamps, transaction dates, effective dates, or recorded dates. Holiday and working-day references do not automatically determine statutory, payroll, banking, accounting, or module-specific obligations.

#### C. Indian Number and Currency Settings

This domain governs INR and ₹ presentation; Indian digit grouping and lakh/crore presentation; permitted amount-display conventions; decimal-place presentation within the applicable domain's monetary precision rules; negative-amount presentation; and common number formatting.

Approved starting amount-display preference is two decimal places where the consuming domain permits it, with a minus sign for negative amounts. These are presentation defaults only; domain-required precision and rounding prevail. Foreign-currency selection, foreign-currency transactions, exchange-rate management, and multi-currency accounting are outside the approved scope. Monetary precision, rounding, tax treatment, accounting calculations, and authoritative transaction values remain governed by the relevant Business Module and applicable law. Display preferences must not change stored amounts or financial results.

#### D. Indian Measurement and Units Settings

This domain governs shared Metric references such as kilogram, gram, metric tonne, metre, centimetre, millimetre, litre, and millilitre; India-relevant business units such as square metre, square foot, and acre where applicable; shared unit references and explicitly defined conversions; and permitted default unit preferences.

A shared unit reference does not make that unit applicable to every module or transaction. Product-, inventory-, accounting-, logistics-, and other domain-specific permitted units, conversion precision, and authoritative quantity calculations remain owned by the relevant Business Module. Presentation conversion must not silently alter a transaction's source quantity or source unit.

#### E. Indian Regional and Address Settings

This domain governs India as the fixed country context; Indian States and Union Territories; Districts and relevant administrative references; PIN Code references and validation support where available; Indian address structure and presentation; and regionally applicable shared reference data.

Reference data does not itself prove residence, a Business Identity's legal address, a GST Place of Business, or legal eligibility. Address ownership and verification remain with the relevant identity or business domain.

#### F. Indian Business Defaults

This domain governs common Indian business-context defaults, including Financial Year defaults, general business-calendar defaults, general working-day defaults, common business-operating preferences not owned by a specific Business Module, and other expressly governed shared India-specific business defaults.

The starting general working-week default is Monday–Saturday with Sunday as weekly holiday; actual business hours and applicable year/State/business holiday calendars must be configured where consumed. Do not infer a contractual service calendar, statutory obligation, paid entitlement or actual availability from this default. Default unit preferences are selected by the applicable supported operation/module; no universal source-quantity conversion. The default Financial Year is **1 April through 31 March**. An alternative may be used only where permitted for the relevant business and purpose, supported by applicable domain rules, and explicitly authorized at the appropriate governance level. This default is not a universal legal requirement for every business, entity, report, or statutory purpose.

General defaults do not replace Accounting, Tax/GST, Human Resource Management and Payroll Management, Inventory, POS, Finance/Payment, or other domain rules. Statutory accounting treatment, tax periods and returns, payroll periods, inventory valuation periods, and domain-specific calendars remain governed by their respective Business Modules and applicable law.

### 6B.4 Governance paths and configuration authority

Global Business Settings respects distinct platform/service-provider and customer-business governance paths. These are not one universal structural hierarchy.

**Path A — Platform and Service Provider governance**

1. **Main Portal** establishes mandatory India-only product boundaries, platform defaults, approved language availability, shared Indian reference-data governance, and mandatory platform policies.
2. **Sub-Portal** may configure or administer only Service Provider-scoped settings and operational preferences expressly delegated by Main Portal. A Sub-Portal is not a structural parent of an Organization and does not automatically control or override that customer's business settings.
3. A Sub-Portal's settings remain separate from customer-business settings and another Sub-Portal's private settings.

**Path B — Customer Business governance**

1. **Organization** governs its eligible business settings and establishes applicable defaults for its direct structural Distributor and Shop children.
2. **Distributor and Shop** may maintain independently applicable settings only where the setting permits it and the entity has explicit authority to override or customize the inherited value.
3. Organization → Distributor / Shop may govern inheritance for customer-business settings. It does not create a relationship to a Sub-Portal's service-provider configuration.
4. Settings must not propagate to sibling Organizations, Distributors, Shops, or unrelated contexts unless an explicit approved inheritance rule applies.

**Path C — User preferences**

1. A User may maintain individual presentation preferences only where the setting supports User-level preference.
2. User preferences are subordinate to mandatory platform policy and applicable business settings.
3. User preferences cannot change authoritative business settings, business records, legal particulars, financial calculations, transaction values, time-zone rules, or domain-owned policy.
4. There is no User-selectable time zone or foreign currency.

These paths do not grant authority by role name, structural position, service-provider association, or access to a settings interface. The actor requires explicit Permission and any required Delegated Authority or approval.

### 6B.5 Configuration, inheritance, applicability, and override

All Global Business Settings are subject to Section 10. Each setting must identify its purpose, owning domain, eligible contexts, governing authority, default, inheritance path, permitted override levels, allowed values, effective date, version/change history, and audit requirements as applicable.

Main Portal's mandatory India-only boundaries are non-overridable through Sub-Portal, Tenant, Organization, Distributor, Shop, or User configuration. This includes India-only country scope, INR-only currency, IST-only time zone, and the English-only application-language boundary. Approved purpose-specific non-English communication-template variants do not create a general language scope or localization preference.

Within those fixed boundaries, Main Portal may establish platform defaults and mandatory policies; Sub-Portals may manage only delegated Service Provider-scoped settings; Organizations may configure eligible customer-business settings and defaults for their direct children; Distributors and Shops may override inherited settings only where explicitly permitted; and Users may set only supported personal presentation preferences. No lower-level setting may change a higher-level value or affect a sibling/unrelated context. Applicability must be explicit.

### 6B.6 Separation from Business Module ownership

Global Business Settings must not take ownership of:

- GSTIN, GST Taxpayer Profile, GST Registration, GST Registration Assignment, GST applicability, taxpayer eligibility, or statutory GST determinations.
- GST rates, tax classification, tax calculation, tax liability, returns, or tax-period rules.
- Invoice numbering, invoice lifecycle, or domain-specific document numbering.
- Accounting policies, chart of accounts, ledger rules, accounting treatment, financial statements, or authoritative accounting calculations.
- Payroll, salary, employee statutory benefits, attendance, leave, or HR-specific calendar rules.
- Product-specific units, product master data, inventory quantity rules, stock valuation, or inventory conversion calculations.
- Business Identity, Legal Identity, Professional Identity, statutory particulars, or verified business addresses.
- Bank accounts, payment instruments, payment-provider configuration, settlement, or Finance/Payment rules.

Global Business Settings may provide a shared default, display convention, or reference dataset only where the relevant Business Module explicitly consumes it and retains ownership of its rules and authoritative records. A shared default never establishes statutory eligibility or legal compliance by itself.

### 6B.7 Data integrity, audit, and cross-service safeguards

1. Stored timestamps and authoritative transaction dates remain independent of date/time display preferences.
2. Language preferences do not translate, replace, or alter authoritative legal names, source records, or transaction meaning.
3. Number and currency display preferences do not change stored amounts, calculations, or accounting results.
4. Unit presentation or conversion does not silently change source quantities or source units.
5. Shared regional reference data is not proof of legal identity, address, registration, or eligibility.
6. Every read or change preserves applicable Service Scope, business context, User Assigned Authority Scope, Permission, purpose limitation, and strict Business/Tenant Data Isolation.
7. Configuration changes, overrides, effective dates, and their authorizing authority are auditable under the applicable Audit Trail rules.
8. Localization & Reference Data Services under Section 6A may provide infrastructure and reference datasets; Global Business Settings governs approved CBMS defaults and applicability. Neither takes ownership of domain-specific business rules.

### 6B.8 Relationship to Platform-wide Services

Global Business Settings is a governed configuration/business-settings responsibility that may use Platform-wide Services, particularly Configuration & Policy Management Services and Localization & Reference Data Services. Those services provide infrastructure and common capabilities; they do not determine a setting's business meaning, authority, or domain ownership.

The India-only scope is a product/business boundary, not a technical internationalization authorization. Generic technical capabilities in B6 do not authorize international country, currency, or time-zone support, or an alternative application UI language: the application UI remains English-only, English remains the permanent default and preferred communication language, approved purpose-specific non-English communication-template variants remain separately governed, country and regional references remain India-specific, currency remains INR, and time-zone handling remains IST / Asia/Kolkata. Language-resource implementation, formatting libraries, reference-data storage, and service decomposition remain outside this business and logical-architecture decision.

---

## 6C. Accounting Management

### 6C.1 Approved architectural classification and purpose

**Accounting Management is an independent Business Module.** Its classification and the business/logical architecture scope in this Section were explicitly approved by the project owner on 19 November 2026.

Accounting Management is responsible for the governed recognition, classification, recording, posting, control, reconciliation, and financial reporting of the financial effects of business activities within its authorized Accounting Contexts and Books of Accounts. It owns its Accounting Policies, Chart of Accounts, Account Groups, Ledger Accounts, Voucher Types, Accounting Vouchers, Journal Entries, Ledger Postings, Accounting Period controls, and authoritative Accounting records.

The Module is not merely a data-entry facility or a collection of financial reports. It is the authoritative accounting domain for the Books of Accounts it governs. It must support the full accounting lifecycle while preserving the source-domain ownership of Sales, Purchase, Inventory, POS, GST/Tax, Finance/Payment, Human Resource Management and Payroll Management, Business Identity, and other Business Modules.

This Section establishes Business and Logical Architecture responsibilities. It does not prescribe database schemas, API endpoints, application screens, software packages, deployment units, or implementation technologies.

### 6C.2 Foundational accounting principles

1. **Double-entry by default:** CBMS's default Accounting model is Double-entry Accounting. Every posted Accounting Entry set must have equal total debits and credits. A single transaction may contain multiple debit and credit lines.
2. **Accrual by default:** The default recognition basis for general-purpose Accounting Books is accrual basis. A cash basis or other alternative may be used only where the applicable law and Accounting Framework permit it and an authorized, effective-dated Accounting Policy expressly enables it. This is a product default, not a claim that every Indian business is legally required to use the same basis.
3. **Authoritative records:** Each Book of Accounts has a clearly identified accountable owner and one authoritative set of posted records. Reports, exports, exchange packages, caches, and external copies do not replace those records.
4. **Traceability:** Every posted record must be traceable to its originating source, authorized manual action, migration batch, or other valid accounting basis.
5. **No silent mutation:** Posted records must not be silently overwritten or destructively altered. Corrections must preserve the original record and use governed reversal, adjustment, or correction records.
6. **Domain separation:** Accounting owns the accounting treatment and accounting records, not the original commercial, operational, tax, payment, inventory, payroll, or identity records owned by other domains.
7. **India-only boundaries:** Accounting operates within the approved India-only, INR-only, IST-only, English-only application UI, approved communication-template variants, and regional boundaries in Sections 2 and 6B. Foreign-currency accounting and multi-currency operation are outside the approved product scope. A source import containing foreign-currency transactions must be identified as an exception; it must not be silently converted or posted as INR.
8. **Framework compliance:** Accounting Frameworks and Policies must reflect the legal and professional requirements applicable to the actual entity and purpose. Configurability cannot be used to select an inapplicable standard or override mandatory requirements.

### 6C.3 Accounting Contexts and Books of Accounts

1. Accounting Context and Book of Accounts are separate concepts. An Accounting Context defines the accountable business/legal scope and governance; a Book of Accounts is the coherent set of accounting records maintained for a defined purpose within that context.
2. Every statutory Book must have exactly one accountable Legal Identity. Separate Legal Identities must maintain separate authoritative statutory Books. Common ownership, common branding, common service provider, common Organization-level ownership rules, or a Distributor–Shop Mapping does not merge their Books.
3. One Legal Identity may maintain more than one Book where a distinct statutory, regulatory, management, operational, or other expressly governed accounting purpose justifies it. Each additional Book must have a defined purpose, owner, policy, scope, effective period, and reconciliation relationship. It must not create a competing or ambiguous authoritative statutory record.
4. Multiple Professional Identities, branches, Shops, departments, or operating locations under the same Legal Identity may ordinarily be represented in the same statutory Books using authorized Accounting Dimensions, Cost Centres, or other attribution rules. A separate Professional Identity alone does not require a separate statutory Book.
5. Where a Distributor or Shop has a distinct Legal Identity, its statutory Accounting Books must be separate from the Books of another Legal Identity. Where it operates under a Legal Identity shared with other Professional Identities, the relationship to that Legal Identity must be explicitly verified and its transactions attributed through approved dimensions or other governed accounting arrangements.
6. A Shop's optional Legal Identity must not be invented or inferred from its Professional Identity, Owner ID, Parent Organization, address, or Mapping. The accountable Legal Identity for its accounting must be explicitly established.
7. An Accounting Context may contain multiple Books for the same accountable Legal Identity and approved purposes. A consolidated reporting group may refer to Books of multiple legal entities only under explicit authority and applicable accounting/reporting rules. Consolidation does not merge the underlying Books, Legal Identities, Ownership Links, Tenant boundaries, or source records.
8. Accounting applicability, Book creation, access, consolidation, and reporting must not be inferred from structural placement, ownership, Service Provider association, Subscription Coverage, or User Role. Explicit authority, Permission, and applicable scope are required.

### 6C.4 Accounting Frameworks, Policies, and recognition basis

1. Accounting must support the Indian Accounting Framework applicable to each entity and reporting purpose, including Ind AS, Accounting Standards (AS), or another framework permitted or required under applicable Indian law and authoritative regulation.
2. Framework applicability must be determined from the actual legal/entity classification, regulatory status, sector, reporting purpose, and effective law. The platform may provide governed applicability profiles and guidance, but a User must not freely select an inapplicable framework.
3. Applicable Accounting Frameworks, statutory presentation requirements, and accounting rules must be maintained as versioned and effective-dated rule profiles. Changes in authoritative law or standards must be reviewed and introduced through governed updates; existing posted records and historical reports must retain their applicable historical basis.
4. Accrual basis is the default recognition basis for general-purpose Books. Cash basis or another recognition approach may be enabled only where legally and professionally permitted for the specific entity and purpose. Cash-oriented management views must not alter accrual-based statutory Books.
5. Double-entry is the default and mandatory basis for all ordinary posted CBMS Accounting Entries. Any exceptional statutory or legacy source representation must be normalized, reconciled, and accepted into the CBMS Double-entry model before it becomes authoritative.
6. Accounting owns accounting policies, recognition within the applicable framework, account classification, measurement and presentation of its financial records. GST/Tax owns tax determinations and statutory tax rules; Inventory owns product/stock quantity and inventory valuation determinations; Finance/Payment owns payment execution and settlement source records.
7. The default Financial Year remains 1 April through 31 March. Any alternative is permitted only under the existing Section 6B rules and the applicable Accounting Framework and domain requirements.

### 6C.5 Chart of Accounts, Account Groups, and Ledger Accounts

1. Each Book must have a governed Chart of Accounts containing hierarchical Account Groups and Ledger Accounts.
2. The Chart of Accounts must provide a coherent baseline classification for assets, liabilities, equity/capital, income, and expenses, together with any further classifications required by the applicable Accounting Framework and reporting needs.
3. Main Portal may govern protected foundational classifications, standard templates, identifiers, and minimum reporting requirements. Authorized businesses may create additional Groups and Ledgers, subject to classification integrity, applicability, and reporting rules.
4. Account Groups classify Ledger Accounts and may form parent-child hierarchies. Ledger Accounts hold the accounting balances and transaction postings.
5. Ledger Accounts may reference Customer, Supplier, Bank Account, Tax, Business Identity, Product/Inventory, Employee/Payroll, or other domain records where required. Such a reference does not transfer ownership of the referenced record to Accounting.
6. A shared party or business identity may be referenced by multiple Accounting Books only where each Book has its own authorized accounting relationship. The reference must not merge the Books or grant cross-business access.
7. System templates and custom Charts of Accounts must be versioned or otherwise controlled so that changes do not silently rewrite historical classifications or financial statements.

### 6C.6 Voucher Types, Accounting Vouchers, Journals, and Posting

1. Accounting must support distinct Voucher Types and Accounting Vouchers. A Voucher Type classifies the accounting purpose and defines permitted structure, numbering, validation, approval, and posting behaviour. A Voucher records a particular accounting transaction or adjustment.
2. The foundational Voucher Type set must include the common accounting purposes of Contra, Payment, Receipt, Journal, Sales, Purchase, Debit Note, and Credit Note. Further types may be added when justified by business and accounting requirements. These names are conceptual accounting types and do not transfer Sales, Purchase, Tax, POS, or Payment domain ownership to Accounting.
3. Authorized businesses may configure permitted Voucher Types, numbering series, prefixes/suffixes, effective-date rules, narration requirements, approval conditions, and validated posting templates. Protected system controls and mandatory framework requirements cannot be overridden.
4. A Voucher may contain multiple Accounting Entry Lines. Each line must identify its Ledger Account, debit or credit amount, applicable Book and period, and permitted source and analytical references. Each posted Voucher's total debit must equal its total credit.
5. Journal Entries and Ledger Postings are derived from the approved Accounting Voucher and are maintained as authoritative accounting records. A Voucher, its Journal Entry, and its resulting Ledger postings are related but distinct conceptual records.
6. Voucher states must support controlled preparation and posting, including Draft, Validated, Pending Approval where applicable, Posted, and reversal/correction conditions. Exact state applicability may vary by Voucher Type and approved policy.
7. Posting must require valid Book, period, accounts, balanced entries, required source evidence, applicable approvals, and Permissions. A successful source transaction or an Event Message does not by itself prove that accounting posting has completed.
8. A posted Voucher must not be silently edited or deleted. Corrections must use traceable reversal, adjustment, or correction records with explicit links to the original Voucher and appropriate effective dates.
9. Voucher numbering must be unique within its defined numbering scope and governed series. Source-system Voucher Numbers must also be retained as external references where imported; they must not replace CBMS's own identity and uniqueness rules.

### 6C.7 General Ledger, Sub-ledgers, and Outstanding Allocation

1. Accounting owns the General Ledger and the balances derived from posted entries in each Book.
2. Sub-ledgers may provide party-wise or obligation-wise detail for control accounts such as Trade Receivables and Trade Payables. Sub-ledger totals must reconcile to their corresponding control Ledger Accounts.
3. Outstanding Allocation must support relevant bill-wise or obligation-wise references, including advances, new references, settlement against existing references, partial settlement, and on-account amounts where applicable.
4. Customer and Supplier identities and original Sales/Purchase documents remain owned by their source domains. Accounting maintains its ledger references, balances, allocation history, and accounting treatment.
5. Cash, Bank, Loan, Tax, Inventory, Fixed Asset, Income, Expense, Receivable, Payable, Equity, and other appropriate Ledger classifications must be supported where applicable to the Book and Accounting Framework.

### 6C.8 Cost Centres, Cost Categories, and Accounting Dimensions

1. Accounting must support Cost Centres and Cost Categories for permitted income, expense, cost, and profit analysis.
2. Cost Centres may be hierarchical and may represent departments, branches, projects, activities, people, operating units, or other management dimensions.
3. Cost Categories may enable parallel allocation of the same eligible transaction across different analytical sets. Governed allocation templates or classes may automate permitted percentage-based or rule-based allocations.
4. Additional Accounting Dimensions may be introduced through explicit, versioned extension rules. Each dimension must define its meaning, eligible accounts/transactions, applicability, validation, aggregation, reporting, and access rules.
5. A Cost Centre or Accounting Dimension is not a Business Entity, Legal Identity, Ownership Link, structural parent-child relationship, Tenant, User Scope, or Permission. Mapping an Accounting Dimension to a Shop, Distributor, branch, or department does not create or modify those separate relationships.
6. Allocation rules must be traceable, effective-dated where applicable, and reconcilable to the original posted amount. They must not duplicate the underlying financial transaction.

### 6C.9 Management Accounting Information and Planning Boundary

1. Accounting may provide management-accounting information derived from its authoritative posted records, including cost analysis, profitability analysis, margin analysis, financial performance analysis, and actual-versus-plan comparisons where an authorized planning source exists.
2. Accounting owns the accounting classifications, actual financial amounts, accounting calculations, and accounting-originated analytical results. It does not thereby own enterprise-wide business planning, operational plans, workforce plans, sales plans, procurement plans, or the creation and approval of all budgets and forecasts.
3. Budgets, forecasts, targets, and plans are planning records. Their creation, revision, or approval does not itself create a posted financial transaction or alter the General Ledger.
4. A business-planning or budget-management capability/module, where provided, owns its planning records, planning workflow, versions, targets, and approved budget baselines. It consumes Accounting actuals through explicit contracts; Accounting consumes approved budget/plan references needed for financial comparison without becoming their source of truth.
5. A budget or forecast may be financially structured and may use approved Accounts, Accounting Periods, and Accounting Dimensions, but those references do not transfer planning ownership to Accounting.

### 6C.10 Fixed Asset Accounting Boundary

1. Accounting owns the financial accounting treatment and records for fixed assets, including acquisition cost, capitalization, depreciation, impairment, revaluation where applicable, disposal, and related disclosures and ledger treatment, under the Accounting Framework applicable to the Book.
2. Accounting may maintain the financial fixed-asset register and accounting attributes needed to support capitalization, depreciation, impairment, disposal, ledger balances, and financial reporting. This register is not a substitute for a full operational Asset Management record.
3. Physical asset master administration, custody, location, assignment, maintenance, repair, inspection, insurance administration, utilization, and operational asset lifecycle belong to a separate Asset Management responsibility/module where that capability is provided. Accounting receives approved asset events and references and records their financial effects.
4. Asset Management and Accounting must use explicit shared Asset Identity and Asset Event references, with Accounting retaining ownership of financial values and postings and Asset Management retaining ownership of operational asset facts.
5. Fixed Asset Accounting must follow the Accounting Framework applicable to the Book and must not hard-code one depreciation, useful-life, or valuation rule for every asset and business.

### 6C.11 Accounting Periods and Closing

1. Each Book must have explicitly defined Accounting Periods within its applicable Financial Year and Accounting Framework.
2. The default Financial Year is 1 April through 31 March, subject to Section 6B. An alternative requires applicable domain support and explicit authorization.
3. Accounting must support opening balances, period transactions, adjustments, closing balances, period review, closing, and controlled reopening.
4. A closed period must be protected against unauthorized postings and changes. Reopening requires explicit Permission, applicable approval, a recorded reason, and Domain History/Audit Trail evidence.
5. Period closing must not delete or rewrite source transactions, posted entries, or previous closing evidence. Opening balances for a subsequent period must be traceable to the prior authorized closing state and permitted adjustments.

### 6C.12 Reconciliation

1. Accounting must provide reconciliation capabilities for its own records and for authorized comparisons with external or other-domain source records.
2. Reconciliation may include Bank-to-Ledger, Customer/Supplier sub-ledger-to-control-ledger, source-transaction-to-accounting-posting, Inventory valuation-to-accounting, GST determination-to-accounting, Payment/Settlement-to-accounting, and migration-source-to-imported-record comparisons.
3. The source domain remains the owner of its source records. Accounting owns the reconciliation result and accounting adjustments within its own Books; it cannot alter a source-domain record merely to force a match.
4. Reconciliation must identify matches, timing differences, omissions, duplicates, unmatched items, and exceptions. Resolution must be authorized, traceable, and must not silently change posted records.

### 6C.13 Financial Statements and Reporting

1. Accounting owns the authoritative accounting calculations and financial content for Trial Balance, General Ledger, Profit and Loss Statement, Balance Sheet, Cash Flow Statement where applicable, and other financial statements required by the relevant Accounting Framework.
2. It must support ledger, voucher, day-book, period, receivables, payables, cost-centre, cost-category, and other relevant accounting reports.
3. Financial statements must use the applicable Accounting Framework, Accounting Policies, approved Book scope, reporting period, and effective rules. Presentation and calculations must not be determined solely by a User display preference.
4. Consolidated reporting across Books or Legal Identities may be produced only where the relationship, authority, reporting purpose, and applicable Accounting Framework permit it. Consolidated reporting does not merge underlying Books, Legal Identities, ownership, or data boundaries.
5. Shared Reporting & Analytics infrastructure may distribute, visualize, or analyse accounting reports under authorization. It does not own Accounting calculations, accounting classifications, or authoritative financial statements.
6. GST returns, tax determinations, payroll reports, payment statements, and inventory valuation reports remain owned by their respective Business Modules. Accounting may provide its own accounting views and authorized references to those domains.

### 6C.14 Integration with other Business Modules

1. Accounting receives authorized source transactions or domain facts from Sales, Purchase, POS, Inventory, Warehouse Management, GST/Tax, Finance/Payment, Human Resource Management, Payroll Management, Subscription/Billing, and other eligible Business Modules through explicit contracts.
2. The originating Business Module retains ownership of the original transaction, source document, operational lifecycle, and domain rules. Accounting owns only its accounting interpretation, Voucher, Journal Entries, Ledger Postings, balances, and accounting history.
3. Each source-to-accounting mapping must identify the source event/record, eligible Book, Voucher Type, Ledger mapping, tax/valuation/payment references where applicable, effective Accounting Policy, posting status, and correction behaviour.
4. Mapping and posting rules must be versioned and effective-dated. A change in a source module or a mapping must not silently rewrite already posted accounting records.
5. Source transaction status and Accounting Posting status are separate. A source transaction may exist before its accounting posting; a failed or pending posting must be visible as an exception and must not be represented as completed accounting.
6. Event publication, API success, payment success, invoice issuance, stock movement, or a POS checkout does not independently establish that the corresponding Accounting Voucher has been validated and posted.
7. Duplicate source events or retries must not create duplicate Accounting Vouchers or postings. Corrections to source transactions must trigger governed accounting adjustment, reversal, or reprocessing rules without deleting the prior accounting history.
8. Accounting must not directly take over or independently recreate the source domain's validation logic. It validates the accounting requirements and the integrity of the data needed for its own posting.

### 6C.15 Domain Ownership Boundaries and Exclusions

Accounting Management owns accounting treatment and accounting records, not the following originating responsibilities:

- **Business Identity:** Legal Identity, Professional Identity, Owners, statutory identity particulars, and verified business identity records.
- **GST/Tax:** GSTIN, GST Taxpayer Profile, GST Registration, GST applicability, tax classification, tax rates, statutory tax calculation, tax liability determination, returns, and tax compliance records.
- **Finance/Payment:** Bank Account ownership/administration, payment instruments, payment initiation/execution, collection, settlement, payment-provider configuration, and authoritative payment records.
- **Sales:** Customer-facing sales lifecycle, commercial sales terms, sales order, original Sales Invoice, delivery, and Sales Returns.
- **Purchase:** Supplier-facing purchase lifecycle, purchase terms, purchase order, original Purchase Invoice, goods receipt ownership where assigned, and Purchase Returns.
- **Product/Item Management:** Product and item master definitions, variants, product attributes, product classifications, and commercial product identity.
- **Inventory Management:** Authoritative stock quantities, stock ledger, reservations/availability, stock states, batch/serial/expiry-controlled stock facts, and inventory valuation determination.
- **Warehouse Management:** Warehouse facilities, zones, aisles, racks, shelves, bins, handling-unit placement, warehouse work, and physical warehouse execution.
- **POS:** Checkout, sales capture, POS operational transaction, and POS-specific lifecycle.
- **Human Resource Management:** Employee identity and employment records, recruitment, employment relationships, attendance, leave, workforce administration, and HR policies.
- **Payroll Management:** Payroll calculations, payroll runs, payslips, statutory payroll deductions/obligations, and authoritative payroll records.
- **Subscription/Billing:** Commercial Account, Subscription, Plan, Entitlement, subscription invoice, and commercial billing lifecycle as defined by Section 14.
- **Platform-wide Services:** Shared authorization, security, approval execution, messaging, integration infrastructure, file/document infrastructure, and reporting infrastructure.

Accounting may maintain corresponding Ledger Accounts, accounting references, posting records, or reports where necessary. Such records do not transfer source-domain ownership.

### 6C.16 External Accounting-System Data Exchange and Optional Tally Adapter

1. The External Accounting Data Exchange Model is a vendor-neutral import/export boundary. It translates selected external Accounting data into or from CBMS's canonical Accounting contracts; it does not define CBMS's internal Accounting concepts, policies, Books, or authoritative records.
2. A Tally Data Exchange profile and Tally Compatibility Adapter are optional. They are relevant only when a customer needs a supported Tally data-transfer path. They are not mandatory platform features, and Tally's internal structures, labels, workflows, defaults, or version-specific behaviour must not determine CBMS's Accounting model or any other Business Module's architecture.
3. Every external Accounting exchange must use the shared Integration & API, Security, Authorization, and Audit capabilities. Accounting validates and accepts only Accounting-owned records. Data belonging to Product/Item Management, Inventory, Warehouse, GST/Tax, HR, Payroll, Finance/Payment, Sales, Purchase, POS, or another domain must be routed to that domain and accepted under its own rules.
4. Import scope must be selected according to the business-continuity need, source availability, data quality, legal/authorization constraints, and supported exchange capability. Importing all source records, historical customizations, or every source-system feature is not mandatory. Source masters, opening balances, transactions, and supporting references are imported only to the extent they are relevant, available, valid, sufficiently detailed, and accepted by the receiving domain.
5. CBMS's approved Accounting model and policies remain authoritative after onboarding. For example, source data maintained under a single-entry approach must not cause CBMS to adopt that approach where CBMS's approved Accounting model requires double-entry by default. Conversion to CBMS records is permitted only where reliable source facts and approved, traceable mappings are sufficient. Missing or ambiguous accounting facts must be reported for authorized resolution; the adapter must not invent entries, balances, dates, counterparties, or accounting explanations.
6. Export must provide the selected CBMS Accounting data needed for business continuity in a format and structure that the intended receiving system is documented to accept. An export is not a promise to recreate the customer's former system configuration, customizations, workflows, or proprietary company backup. Any claimed import compatibility at the destination must be supported by documented and validated capabilities.
7. Tally-specific format/version support, where required, is verified against the applicable official Tally exchange documentation and remains confined to that optional adapter. The same vendor-neutral exchange boundary must permit other supported Accounting System adapters without changing CBMS's canonical model.
8. External exchange success does not itself create or post an Accounting record. Every imported record must pass the receiving domain's mapping, validation, authorization, reconciliation, and acceptance controls.

### 6C.17 Accounting Data Import, Migration, and Onboarding

1. Accounting must support complete historical migration, opening-balance migration, and selective migration for eligible source systems and approved scopes.
2. Migration may include Chart of Accounts, Account Groups, Ledgers, opening balances, Accounting Vouchers, Journal Entries, Ledger balances, bill-wise/sub-ledger references, Cost Centres, Cost Categories, Accounting Period references, narrations, and supporting references to the extent available and valid.
3. Data owned by Product/Item Management, Inventory, Warehouse Management, GST/Tax, Human Resource Management, Payroll Management, Finance/Payment, Sales, Purchase, POS, or another domain must be routed to and accepted by that domain under its own rules. An accounting migration must not silently absorb source records owned by another Module.
4. Every migration must identify the source system/company, source period, extraction method, source version where known, selected scope, accountable Business Identity/Legal Identity, mapping version, and import batch.
5. Migration must use controlled stages: source inspection, mapping, staging, validation, duplicate detection, exception handling, preview, reconciliation, authorized approval, acceptance, and post-migration verification.
6. Imported records must preserve available source identifiers, source voucher numbers, original dates, narrations, references, and provenance. Missing or transformed information must be identified; the system must not invent source facts.
7. A migration must not silently omit invalid records, coerce foreign-currency values into INR, overwrite existing Books, or create duplicate transactions. Unsupported or ambiguous records must be reported as exceptions for authorized resolution.
8. Imported historical records may become authoritative posted records only after the required validation, mapping, reconciliation, and approval. Records that cannot be verified must remain staged, rejected, or otherwise clearly unaccepted; they must not be presented as valid posted accounting.
9. Re-running a migration or retrying an import must be idempotent within the defined source and batch identity. Duplicate protection and correction handling must preserve traceability.
10. The migration record must retain the source, batch, results, record counts, exceptions, reconciliation outcomes, acceptance decision, and responsible authorization.
11. Migration options must be configurable by source, Book, historical period, record type, and permitted Business Context. The selected mode must not weaken Accounting Integrity or legal retention requirements.

### 6C.18 Accounting Data Export, CA/Auditor Support, and Records Access

1. Accounting must support scoped exports of Chart of Accounts, Groups, Ledgers, Vouchers, Journal Entries, Ledger Transactions, Trial Balance, Financial Statements, sub-ledger/outstanding detail, Cost Centre/Category reports, Reconciliation results, and other authorized accounting records.
2. Exports may be provided in structured machine-readable formats and human-readable reports suitable for the recipient and target system. Format availability and import compatibility must be stated accurately; a report format is not automatically a round-trip data-exchange format.
3. An Audit Data Package may contain the selected Accounting records and necessary supporting references from other Business Modules, but cross-domain information must be obtained through the source Module's authorized contract and Permissions.
4. CA/Auditor access must be explicitly granted, purpose-limited, scoped to the relevant Business Identity, Legal Identity, Books, periods, records, and functions, and read-only by default. A CA/Auditor designation does not independently grant access to any business or its data.
5. An Audit Data Package must carry enough provenance and scope information to identify the Book, accountable identity, period, extraction time, selected record categories, record counts, exceptions, and reconciliation status. Its creation must be auditable.
6. Exporting data does not transfer ownership of the original records or authorize the recipient to alter CBMS Books. An export is a copy or representation for its authorized purpose.
7. An Audit Data Package is not an audit opinion, certification, statutory return, or assurance that all external compliance requirements have been met.
8. Accounting record retention, retrieval, archival, and legal hold must follow the applicable law for the relevant entity and record type, together with authorized platform policy. No single retention duration is presumed to apply to every Business Entity or record category.

### 6C.19 Fixed Asset Accounting and Management Accounting

1. Accounting includes the financial recognition and accounting records for fixed assets: acquisition cost, capitalization, depreciation, impairment, revaluation where applicable, disposal, and related disclosures and ledger treatment.
2. Physical asset custody, location, maintenance, repair, assignment, and operational lifecycle remain separate from Fixed Asset Accounting and belong to the appropriate operational domain/capability.
3. Accounting may include Management Accounting capabilities for internal budgets, forecasts, cost/profit analysis, and actual-versus-budget reporting.
4. Budgets and forecasts are planning records and do not alter the General Ledger merely by being created or approved. Actual financial transactions are posted through the normal Accounting Voucher and Posting controls.
5. Asset and Budget capabilities must be configurable and extensible, but their rules must remain consistent with applicable Accounting Frameworks and other domain ownership boundaries.

### 6C.20 Configurability, Extensibility, Customization, and Applicability

1. Chart of Accounts, authorized Account Groups, Ledgers, Voucher Types, numbering series, Narration rules, approval conditions, Cost Centres, Cost Categories, Accounting Dimensions, allocation templates, reporting layouts, and migration mappings must be configurable within governed limits.
2. Standard templates may be provided for common Indian business contexts and applicable Accounting Frameworks. A template is a governed starting point, not a substitute for evaluating the actual entity and purpose.
3. Authorized businesses may customize permitted accounting workflows, analytical structures, and reports without creating uncontrolled product forks or changing another business's configuration.
4. Extensions may add new Accounting Dimensions, Voucher Types, source mappings, reports, and external-system adapters through explicit contracts and versioning.
5. Applicability must identify the eligible Legal Identities, Books, business contexts, transactions, periods, users, and reporting purposes. A capability must not be enabled universally merely because it exists.
6. Main Portal may establish protected accounting baselines, minimum data integrity rules, approved templates, supported frameworks, and mandatory controls. Lower-level settings may vary only where explicitly permitted and authorized.
7. Business Data Isolation, Tenant Data Isolation, legal ownership, Double-entry integrity of posted records, auditability, and protected system controls are non-overridable.

### 6C.21 Relationship with Platform-wide Services

Accounting consumes shared Platform-wide capabilities without transferring its domain ownership. Relevant services include Authorization; Security & Trust; Approval Workflow; Audit & History Infrastructure; Event & Messaging; Integration & API; File & Document Services; and Reporting Infrastructure.

Platform-wide Services may provide common execution, transport, storage, security, workflow, and presentation capabilities. Accounting remains the authoritative owner of its accounting meaning, policies, posting rules, ledgers, and financial calculations. Each service operation must preserve the relevant Service Scope, Business Context, authorization, purpose limitation, and Business/Tenant Data Isolation.

### 6C.22 Applicability across the Customer Business Architecture

1. Accounting Management may be made applicable to eligible Organizations, Distributors, and Shops, subject to the applicable Legal Identity, Accounting Context, Book, and accounting requirements.
2. Accounting is not automatically mandatory or independently instantiated at every structural level. A Book must be created only where a valid accounting purpose and accountable legal/business context exist.
3. Where multiple Shops, branches, or operating contexts belong to the same Legal Identity, they may be represented within the same statutory Books using appropriate Accounting Dimensions. A separate Professional Identity alone does not require a separate statutory Book.
4. Where an Organization, Distributor, or Shop has a distinct Legal Identity, its statutory Books must remain separate. Shared Owner IDs, Parent Organization, common service provider, Distributor–Shop Mapping, common branding, or common Users do not merge Accounting Books.
5. Accounting access and User assignment must follow explicit User–Business Association, User Scope Mapping, Permissions, Delegated Authority, and applicable approval controls. Accounting Book visibility must not be inferred from hierarchy, ownership, Mapping, or a person's CA/Accountant title.
6. Authorized consolidated reports may be produced across eligible Books where applicable rules permit, but consolidation does not merge source Books or relax their data boundaries.

### 6C.23 Accounting Domain History, Audit Trail, and Retention

Accounting must maintain its Domain History for material accounting-domain changes and lifecycle events, including configuration, Voucher, posting, correction, reversal, period, reconciliation, migration, and export events as applicable. The comprehensive Audit Trail remains a separate Platform-wide record with its own access and retention rules under Section 17A.

Accounting History must not be treated as a substitute for the Audit Trail, operational logs, event messages, or external export records. Retention and archival must follow the applicable statutory requirements for the accountable entity and record category. Where a legal hold or investigation applies, normal archival or deletion must not remove protected records.

## 6D. Business Module Boundaries, Shared Models, and Connectivity Architecture

### 6D.1 Purpose and architectural classification

CBMS must distinguish explicitly between the following architectural classes:

1. **Business Modules:** Independent domain owners responsible for their own business purpose, rules, operations, and authoritative records.
2. **Shared Domain Models and Shared Model Contracts:** Reusable canonical concepts and contracts that let Modules exchange and reference data without merging ownership.
3. **Internal Platform Capabilities:** Reusable services available within CBMS under Section 6A, including Identity, User/Role/Permission support, workflow, configuration, security, messaging, audit, and reporting infrastructure.
4. **Application Client Channels:** Web, desktop, mobile, handheld, and other authorized applications through which people or systems interact with CBMS.
5. **External Connectivity Capabilities:** Governed adapters and contracts connecting CBMS to external applications, systems, devices, service providers, and independently operated portals.
6. **Cross-cutting Functions:** Requirements such as security, auditability, privacy, data isolation, configurability, extensibility, and observability that affect multiple architectural classes but do not take ownership of domain data merely by being cross-cutting.

These classes are not interchangeable. A Shared Model is not a Business Module; an Internal Platform Capability is not a Business Module; an Application Client is not a Business Module; and an External Connector is not a domain owner.

### 6D.2 Business Module independence and separation rules

1. Each Business Module must own one clearly defined business responsibility/domain, its domain rules and policies, its authoritative records, its operational lifecycle, and the contracts through which it interacts with other Modules.
2. A Business Module must not absorb another Module's responsibility merely because the same screen, transaction, workflow, report, operator, or customer action touches both domains.
3. A user-facing workflow may coordinate multiple Modules, but each Module remains authoritative for its own state transition and record.
4. A Module may consume a source record, reference, event, calculation, or result from another Module only through an explicit contract. It must not silently copy the source record and treat the copy as a competing source of truth.
5. Functional size, menu placement, product packaging, Subscription Plan, application deployment, or database grouping does not determine whether something is a Business Module.
6. Shared functionality must be implemented once at the correct shared layer where appropriate; domain-specific validation and business meaning must remain with the relevant Module.
7. An optional capability may be enabled for one eligible business context and disabled for another, provided that this does not weaken Stable Core, legal requirements, data integrity, or cross-domain contracts.

### 6D.2.1 Domain decomposition and composition of related concepts

A common real-world subject must not be treated as one indivisible data model merely because many kinds of information refer to it. CBMS must separate records and capabilities according to their distinct business responsibility, meaning, authoritative owner, lifecycle, applicability, permission/sensitivity, validation, history, and independent configuration needs. The subject's stable identity is used to connect those independently governed aspects through explicit, typed, versioned references and contracts.

For example, Product/Item Management owns Product Definitions, Variants, product attributes and specifications, and catalogue lifecycle. A Product Variant may be referenced by separate Product-declared Price Records, Sales-owned Selling Price Records and Conditions, Purchase-owned supplier-price records, Inventory-owned cost/valuation records, and GST/Tax-owned HSN/SAC Classification Assignments and GST Rate Applicability Rules. The references compose a complete commercial view of the same Variant; they do not convert those responsibilities into Product fields or transfer their authoritative ownership to Product/Item Management.

This principle applies beyond Product/Item Management wherever one business subject has separable aspects—for example, an Employee and its employment, access-account, payroll, attendance, and payment facts; an Asset and its identity, custody, maintenance, depreciation, and accounting facts; or a Customer/Supplier and its identity, relationship, credit, transaction, tax, and settlement facts. These are illustrations of the decomposition rule, not new approvals of the detailed architecture of those domains.

This separation must not become indiscriminate fragmentation. Cohesive facts with the same business meaning, owner, lifecycle, and policy may remain within one model. A separate model or Module is justified by a real responsibility boundary, not merely by the existence of another field. A Shared Domain Model or contract may provide common references and reusable behaviour without creating a universal master, duplicate source of truth, shared-write authority, or new Business Module by implication.

A composed workflow, screen, report, or calculation may assemble data from several owners only through explicit contracts. It must preserve each owner's validation, permissions, effective/version history, provenance, correction lifecycle, and Business/Tenant Data Isolation. The detailed responsibility split for Product, Price, and GST/Tax is governed by Sections 6F, 6G, and 6H.

### 6D.3 Confirmed module boundaries and distinct ownership areas

The following independent Business Modules and boundaries are established in the current architecture baseline:

| Business Module / Domain | Authoritative responsibility | Explicit boundary |
|---|---|---|
| **Accounting Management** | Accounting Contexts/Books, Accounting Policies, Chart of Accounts, Ledgers, Vouchers, Journals, Posting, accounting balances, Reconciliation, and financial statements | Does not own source Sales/Purchase/POS, Inventory, Warehouse, Tax, Payment, HR, Payroll, or Product records. See Section 6C. |
| **Product/Item Management** | Product Definitions, Product Variants, product/variant attributes and classifications, product catalogue identity, product-level/variant-level identifiers, and catalogue lifecycle | Does not own Sales/Purchase/POS transactions, prices as transaction facts, Inventory Ledger/valuation, batch/serial stock lifecycle, or Warehouse physical execution. See Section 6F. |
| **Inventory Management** | Stock ledger, quantities, stock states, reservations/availability, stock movements, stock reconciliation, and inventory valuation | Does not own core Product Master definitions or physical Warehouse execution/layout. See Section 6E. |
| **Warehouse Management** | Warehouse facilities/layout, storage hierarchy, physical stock placement references, handling units, and warehouse work execution | Does not own Product Master, stock valuation, or the authoritative Inventory Ledger. See Section 6E. |
| **Human Resource Management** | Employee/personnel records in the employment context, recruitment, onboarding, employment relationships, attendance, leave, workforce administration, and HR policies | Does not own User Account credentials/roles/permissions or Payroll calculations and authoritative Payroll results. |
| **Payroll Management** | Payroll rules, payroll periods/runs, earnings/deductions, payslips, payroll calculations, statutory payroll obligations, and authoritative payroll records | Consumes authorized employee/employment/attendance facts from HR and produces accounting source facts for Accounting; it does not own employee employment records or payment execution. |

The following are distinct domain ownership responsibilities and must not be folded into the confirmed Modules above. Their precise Business Module Catalogue entries must be governed by the same classification criteria and may be defined in their respective module-boundary workstreams:

- Sales Management and original sales transactions/documents.
- Purchase/Procurement Management and original purchase transactions/documents.
- Point of Sale operations and point-of-sale transaction capture.
- GST/Tax determination, compliance records, and returns.
- Finance/Payment execution, banking, collection, and settlement.
- Asset Management and operational asset lifecycle.
- Enterprise Budgeting and Business Planning.
- Customer, Supplier, and other counterparty-specific relationship management where those responsibilities are established.

The existence of these distinct responsibilities does not authorize one of the confirmed Modules to absorb them. Their eventual classification must be justified through the approved Business Module criteria and must not be assumed from a product capability name alone.

### 6D.4 Internal Platform Capabilities

Internal Platform Capabilities are provided through the approved Platform-wide Services Architecture in Section 6A. They are shared execution and governance capabilities, not duplicate business modules. Their authoritative business concepts remain in the sections and domains that own them.

| Internal capability | Shared capability responsibility | Authoritative source / boundary |
|---|---|---|
| User and identity lifecycle support | Provisioning coordination, account status operations, authentication identity support | User Account and User–Business Association concepts remain governed by Section 15 and applicable identity records. |
| Authentication | Password, OTP, MFA, authenticator and session verification | Identity & Authentication Services (A1); authentication does not grant business permissions. |
| User–Business Association and User Scope support | Association and assigned-context checks | Authoritative association and User Scope rules remain in Sections 7–9 and 15. |
| Role Management | Role definitions, assignment and role lifecycle support | Roles and their scope/meaning remain governed by Section 9; a job title or HR position is not automatically a Role. |
| Permission Management | Permission definitions, assignment and evaluation support | Permissions and action authorization remain governed by Section 9 and A2; a Role does not automatically grant every action. |
| Delegated Authority | Delegation constraints and evaluation | Section 8 remains authoritative. |
| Approval execution | Workflow routing, approval steps, escalation and execution history | Section 11 defines approval requirements and eligible approvers; B3 executes them. |
| Configuration Management | Schema, defaults, inheritance, versions and authorized overrides | Section 10 and A4 remain authoritative. |
| Notification and Communication | Notification decision/routing and approved-channel delivery | B1; it must preserve the absolute no-URL outbound communication rule. |
| Internal Event & Messaging | Event publication, subscriptions, routing, retries and delivery | B5; event delivery is not proof of domain transaction completion. |
| API and Integration infrastructure | Shared interface registry, authentication/authorization enforcement, versioning, throttling and monitoring | B4; domain validation remains with the owning Module. |
| Audit and History infrastructure | Separate Domain History and Audit Trail storage, retrieval and protection | C1 and Section 17A; records remain separate. |
| Search, Reporting and Analytics infrastructure | Shared search, indexing, report rendering, query and export execution | B7; domain calculations and report meaning remain with the relevant Module. |
| File and Document infrastructure | Shared file storage, attachment, retrieval, version and archive capability | B2; business document meaning and ownership remain with the relevant Module. |
| Background processing and scheduling | Shared execution, retry, recurring jobs and workload coordination | C3; the job retains its original authority and business context. |
| Platform and Service Provider administration | Shared platform operation and delegated service-provider administration | C4; Main Portal retains supreme governance. |

User Management, Role Management, Permission Management, and related administration must not be implemented as separate duplicate Business Modules merely because they have substantial interfaces or workflows. Their internal platform responsibilities must be reused consistently by Accounting, Inventory, Warehouse, HR, Payroll, POS, and all other eligible Modules.

A User Account is not an Employee record. An Employee is not automatically a User. A Role is not a job title. A Permission is not a Subscription Entitlement. Authentication is not Authorization. Approval is not Permission. These distinctions are mandatory.

### 6D.5 Shared Domain Models and shared contracts

A Shared Domain Model must define common meaning and references without becoming a universal source of truth. The following Shared Models are established as the cross-domain model families CBMS must support:

| Shared Model / Contract | Canonical meaning | Authoritative owner and consumer boundary |
|---|---|---|
| **Business Identity Reference Model** | Legal Identity, Professional Identity and verified Business Identity references | Business Identity domain remains authoritative under Section 3.7. A reference does not transfer identity ownership. |
| **User / Actor Reference Model** | User Account, System Principal, authenticated actor and permitted business-context references | User Account/identity records remain governed by Sections 9 and 15; employee/personnel records remain HR-owned. |
| **Product/Item Reference Model** | Product Definitions, Product Variants, their attributes and specifications, product tax-classification references/assignment references, optional Family/Group relationships, typed identifiers, Data Carrier references, Trade Packaging Configurations, Product Bundle/Kit compositions, declared MRP/RRP and legally required product/package price declarations, and applicable version/provenance references | Product/Item Management owns catalogue definitions, product/variant/trade-unit identity, product attributes/specifications, and its declared product/package price records. It may retain a reference to the applicable HSN/SAC Classification Assignment but does not own the HSN/SAC Code Registry, GST Rate Applicability Rules, or GST Tax Determination. Inventory, Warehouse, Sales, Purchase, POS, Asset Management, and other consumers retain their own stock, handling, transaction, commercial-price, cost, asset, and operational facts under Sections 6E–6H. |
| **Price Reference and Price Determination Contract** | Typed Price Records, Price Lists, Price Conditions, tax-basis declarations, effective periods, selected-price references, and Price Snapshot references | Price Records remain authoritative in their owning domains: Product/Item Management for declared product/package prices; Sales for selling-price lists and sales conditions; Purchase for supplier quotation/agreement/purchase reference prices; Inventory for its cost/valuation references. A shared contract or reusable determination capability does not create a universal price owner or a separate Pricing Business Module. GST/Tax owns tax determination under Section 6H. |
| **HSN/SAC Classification and GST Rate Applicability Contract** | HSN/SAC Code references, effective-dated classification assignments, GST Rate Applicability Rule references and versions, statutory-source references, and Tax Determination/Snapshot references | GST/Tax owns the HSN/SAC Code Registry, classification-assignment rules, GST Rate Applicability Rules, and GST Tax Determination. Product/Item Management supplies the eligible Product Variant reference for goods; the eligible Service Offering/supply domain supplies the service subject for SAC. Other domains consume tax results through this contract without taking ownership of tax codes or rules. |
| **Unit of Measure and Packaging Reference Model** | Shared units, permitted conversions, product-specific Trade Packaging Configuration references, and quantity presentation | Shared Indian reference units are governed by Section 6B/B6; Product/Item Management owns canonical product-specific packaging definitions, while Inventory, Sales, Purchase, and Warehouse own their operational applicability, precision, quantity, and transaction/stock rules. |
| **Business Location Reference Model** | Business address, site, branch, operating location and facility references | Business Identity/Professional Identity and relevant domain owners retain their source facts. Warehouse-specific locations are governed by Warehouse Management. |
| **Inventory Position Model** | Product, stock quantity, stock state, batch/serial/expiry, ownership/custody references and authorized location references | Inventory owns authoritative stock quantities, states and valuation; Warehouse owns physical placement and execution facts through a shared contract. |
| **Warehouse Location and Handling Contract** | Facility, zone, rack, shelf, bin, handling unit, workstation and warehouse-task references | Warehouse Management owns warehouse topology and task records; Inventory consumes the location/placement references it needs for stock integrity. |
| **Source Transaction and Document Reference Model** | Source Module identity, record identifier, document reference, version/status and provenance | The originating Module owns the original record; consuming Modules retain references and their own consequences. |
| **Accounting Posting Contract** | Source accounting facts, posting references, Ledger mappings, posting status and correction linkage | Accounting owns the Voucher, Journal, Ledger Posting and resulting financial records; the source Module owns the original transaction. |
| **Workforce / Employment Reference Model** | Employee and employment-context references required by other domains | HR owns the Employee and employment records; Payroll and authorized operational Modules consume permitted facts. |
| **External Identifier and Provenance Model** | Source/target system identifiers, mapping, import batch, source version and lineage | The relevant integration/receiving Module governs mappings within its contract; external identifiers do not become CBMS identity or authority. |
| **Event and Change Reference Model** | Event identity, producer, type, context, version, timestamp and correlation/provenance references | B5 provides shared event infrastructure; the producer Module owns the event's business meaning and authoritative state. |
| **File and Supporting Document Reference Model** | File identity, metadata, version, business-document relationship and controlled access | B2 provides file infrastructure; the originating Business Module owns the document's business meaning and access purpose. |

Shared Models are not automatically shared databases, universal master-data screens, or common write permissions. Each model must specify its authoritative owner, allowed consumers, permitted read/write operations, effective dates, versioning, provenance, data classification, and authorization requirements.

A shared reference must not merge separate Legal Identities, Owners, User Accounts, Customer and Supplier roles, Employee and User records, Business Entities, Accounting Books, Inventory owners, Warehouses, or Tenant boundaries.

### 6D.6 Important non-equivalences that must remain explicit

| Concept A | Concept B | Required distinction |
|---|---|---|
| Inventory Management | Warehouse Management | Stock records/quantity/valuation versus physical storage topology and warehouse execution. |
| Product/Item Master | Inventory Position | Product definition versus the stock held for a product at a context/location/status. |
| Warehouse Facility | Business Location | A facility used for warehouse operations versus a general business address/operating location. |
| Warehouse Bin | Inventory Storage Summary | Exact physical slot versus the stock ledger/position represented at a given level. |
| Warehouse Counter | POS Counter | Warehouse work point versus retail checkout/POS operating point. |
| Employee | User Account | Employment identity/relationship versus system login/account identity. |
| HR Role/Job Title | CBMS Role | Employment position versus permission-bearing system role. |
| Role | Permission | Grouping/assignment of capabilities versus authorization to perform a specific action. |
| Business Module | Shared Capability | Domain owner versus reusable platform function. |
| Shared Model | Shared Data Ownership | Common contract/reference versus common authoritative ownership. |
| Application Client | Business Module | Access channel/presentation app versus business responsibility owner. |
| External Connector | External Business Module | Integration adapter versus the domain system or Module that owns business meaning. |
| Accounting Voucher | Source Sales/Purchase/Payment Document | Accounting record versus originating commercial/payment document. |
| External Storage-Location Record | CBMS Warehouse Facility | Source location description versus a governed CBMS facility and physical-execution model; mapping requires sufficient source meaning and must not be presumed. |
| Portal Federation | Business Hierarchy | Cross-system data interaction versus Organization/Distributor/Shop structural placement. |
| Product Definition | Product Variant | Common product identity and shared characteristics versus a specific configured/operational form. |
| Product Variant | Product/Item Instance | A repeatable type/configuration that may have many occurrences versus one individual occurrence. |
| Product Family / Product Group | Product Identity | Optional grouping/classification versus the identity of a Product Definition or Variant. |
| Product Tax Classification | Product Taxonomy | A regulated HSN/SAC assignment used for tax purposes versus a business/product grouping or reporting taxonomy. |
| HSN/SAC Code | GST Rate Applicability Rule | The classification key/reference versus a time- and condition-dependent statutory rate rule; neither is a permanent substitute for the other. |
| Product Variant | GST Tax Determination | The goods subject reference versus the tax-domain decision for a particular supply/transaction context. |
| Product Code / SKU | CBMS Internal Record ID | A business/catalogue identifier with an explicit scope and lifecycle versus an immutable CBMS record identity. |
| Identifier | Barcode / Data Carrier | The typed value that identifies a subject versus the machine-readable representation that carries one or more values. |
| GTIN | CBMS Product Code / SKU | A GS1 trade-item identification key allocated under GS1 rules versus a CBMS/business-defined identifier with its own namespace and scope. |
| Batch / Lot | Serial Number | A group of units sharing a traceability reference versus an identifier for an individual unit or component. |
| Product Packaging Configuration | Warehouse Handling Unit | A defined trade/packaging unit versus a movable logistics carrier/grouping used in physical operations. |
| Product Variant | Product Price | The identity of the priced item versus a price determined and owned by an applicable commercial/pricing domain and context. |
| Product Attribute | Variant Dimension | A descriptive property versus a property explicitly selected to distinguish separately managed variants. |

### 6D.7 External Connectivity and Application Client Architecture

External Connectivity must be treated as a distinct architecture model under the existing Integration & API (B4) and Event & Messaging (B5) Categories. It must not be mixed into the internal Accounting, Inventory, HR, Warehouse, or other Business Module models.

The supported connectivity classes are:

**A. External Business-System Integration**

Examples include optional adapters for external Accounting Systems (including Tally where specifically required), ERP/CRM applications, payment and banking providers, tax/e-invoice services where legally and technically supported, partner systems, and other approved external business applications. These examples do not make any named vendor or connector mandatory.

Each integration must have a registered system identity, purpose, eligible business context, data scope, authentication/trust method, authorization policy, contract/version, mapping, auditability, failure/retry handling, and revocation lifecycle.

**B. Application Client Connectivity**

CBMS must be capable of serving authorized clients through the Web Portal and, where developed, first-party Desktop, Mobile, Warehouse Handheld, and other client applications. Authorized third-party clients may also connect through governed interfaces.

An Application Client is not permitted to connect directly to authoritative storage or bypass CBMS domain contracts. It must use approved interfaces and receive only the data/actions permitted to its authenticated User or System Principal and assigned business context.

First-party Desktop and Mobile applications remain CBMS clients even though they execute outside the central web application. Third-party applications are separately registered External Clients and must receive only explicit, revocable, least-privilege access. Native application authentication must follow current applicable security best practices; external system connectivity or a successful login does not itself grant business access.

**C. Device and Peripheral Connectivity**

Where required, CBMS may support controlled connectivity to scanners, barcode/RFID readers, printers, weighing devices, label systems, payment terminals, and other operational devices. Device identity, registration, trust, authorization, data origin, and action scope must be explicit. A device connection does not become a Business Module or authority grant.

**D. Portal-to-Portal Interoperability**

CBMS must preserve an extensible model for data exchange and synchronization with separately operated portals, including a future portal developed by the project owner. Such interoperability must not be confused with Main Portal/Sub-Portal governance or Customer Business Structure.

The Portal Interoperability Model must support, where authorized:

- Direct API-based exchange or federated query.
- Event-based change notification and selected event sharing.
- Scheduled or incremental synchronization.
- Full-snapshot import/export where justified.
- A controlled central aggregation or reporting layer for selected, explicitly permitted data.
- External identity mapping, source provenance, lineage, reconciliation, versioning, conflict handling, and revocation.

A central aggregation or data-centralization facility must not silently replace the source portal's authoritative records. Every exchanged field or dataset must identify its source of truth, permitted purpose, allowed recipient, scope, retention, and update authority. A receiving portal must not overwrite a source portal's authoritative record unless an explicit bilateral contract grants that exact operation.

Two-way synchronization must not be assumed. Where it is authorized, each field/entity must have a defined write authority, conflict-resolution method, idempotency rule, version/effective-time handling, deletion/retention treatment, and recovery process. Synchronization must not merge Tenants, Business Identities, Owners, Users, Accounting Books, stock ownership, or Portal authority.

### 6D.8 Integration, API, and event contracts

1. Synchronous APIs, asynchronous events, file exchanges, and portal synchronization are different interaction patterns and must have explicit contracts.
2. API contracts must define operations, data schemas, versions, authentication, authorization, error behaviour, pagination/limits where relevant, and compatibility expectations.
3. Event contracts must define event identity, producer, business meaning, permitted consumers, context, version, delivery semantics, duplicate/retry handling, and recovery behaviour.
4. A common event envelope may be used to improve portability, but it must not replace the source Module's domain-specific event schema or validation.
5. External adapters must translate external representations into canonical CBMS domain contracts. They must not make an external vendor's object model the internal authoritative model.
6. Source identifiers, correlation identifiers, external identifiers, mapping versions, and migration/synchronization batch references must be preserved where applicable.
7. Integration credentials, tokens, subscriptions, webhooks, device identifiers, and API keys do not grant unrestricted data or action rights.
8. Each operation must enforce the relevant Business Context, Tenant boundary, User/System Principal, Purpose, Permission, Delegated Authority, approval, data classification, and Main Portal governance rules.
9. Shared interface standards may be adopted where appropriate, including OpenAPI for HTTP API descriptions, AsyncAPI for message/event interface descriptions, CloudEvents for interoperable event metadata, and relevant GS1 visibility standards for supply-chain use cases. Their adoption does not itself approve a particular vendor, deployment topology, protocol, or implementation.
10. External Connectivity must be extensible by adapters and contracts rather than requiring every Business Module to implement each vendor-specific protocol independently.

### 6D.9 Internal versus external capability boundary

1. **Internal capabilities** are those provided within the CBMS Platform-wide Services Architecture and reused by its Business Modules and portals. Examples include User/Identity lifecycle support, Authentication, Role/Permission evaluation, Configuration, Approval, Notification, Audit/History, Event & Messaging, Search/Reporting infrastructure, and Background Processing.
2. **External capabilities** are those enabling CBMS to interact with systems, devices, client applications, services, or separately operated portals outside the relevant internal service boundary.
3. A capability can have both internal and external aspects. For example, Integration & API is an internal shared capability that enables external connectivity; a system-specific adapter, when required and supported, is a connector that uses that shared infrastructure.
4. An Application Client is a consumer of internal capabilities and domain contracts; it is not itself an external business integration merely because it runs on a desktop or mobile device.
5. Each internal or external capability must identify its provider, consumers, source-of-truth owner, authorized context, data scope, contract, lifecycle, security requirements, and failure/recovery rules.
6. No internal or external capability may create a second authoritative User, Role, Permission, Product, Stock, Ledger, Employee, Warehouse, or Business Identity record in conflict with its domain owner.

### 6D.10 Governance and design obligations

Every Business Module, Shared Domain Model, Internal Platform Capability, Application Client, and External Connectivity Capability must be reviewed for:

- One clear responsibility and authoritative owner.
- Explicit inclusions and exclusions.
- Source-of-truth and field-level ownership.
- Relationships and contracts with other Modules.
- Shared-model reuse without duplicate ownership.
- Applicable Business Entity, Tenant, Service Provider, Legal Identity, User, and operational scope.
- Authorization, approval, audit, retention, and data-protection requirements.
- Configurability, customization, controlled overrides, and versioning.
- Extensibility and backward compatibility.
- Failure, retry, reconciliation, migration, and recovery behaviour where relevant.
- Security and strict Business/Tenant Data Isolation.

A capability must remain fixed where integrity, legal compliance, or Stable Core requires it; configurable where legitimate business variation is needed; and extensible where new integrations, clients, models, or domain capabilities may be added. Flexibility never grants permission to violate ownership, authorization, or isolation rules.


### 6D.11 External-System Onboarding, Data Portability, and Customer Offboarding

1. **Independent CBMS architecture:** CBMS's Business Modules, Shared Domain Models, Internal Platform Capabilities, business rules, and authoritative records must be designed from CBMS's approved business requirements. An external system is a data source or destination, not an architectural template. CBMS must not copy another product's overall structure, optional modules, terminology, workflows, customizations, accounting conventions, inventory granularity, or warehouse model merely to simplify an adapter.
2. **Purpose of data exchange:** External-system onboarding/import exists to obtain the selected, relevant data needed to establish or continue the customer's business operations in CBMS. Customer offboarding/export exists to provide the selected CBMS data needed to continue those operations in another system or environment. Data transfer is not a requirement to reproduce the source or destination product.
3. **Domain ownership:** Every imported or exported record must be classified by its business meaning and routed through the relevant CBMS Business Module and its canonical contract. The receiving Module owns validation, acceptance, lifecycle, and authoritative CBMS records. An adapter must not create a competing source of truth or bypass domain rules.
4. **Selective and evidence-based scope:** The exchange scope must be agreed according to business-continuity needs, the customer's authorized purpose, the source/destination's documented capabilities, data availability, quality, granularity, and applicable retention/legal constraints. Neither complete source-system replication nor transfer of every historical or technical record is presumed necessary.
5. **No assumed source capability:** CBMS must not assume that a source customer enabled or used Accounting, Inventory, Warehouse Management, serial/batch tracking, or any other module. Absence of a source record or feature must not be interpreted as proof that the corresponding business activity never occurred, that stock is zero, or that a CBMS capability is unnecessary.
6. **Missing or insufficient data:** Import assessment must distinguish available and mappable data from missing, unsupported, ambiguous, inconsistent, invalid, or insufficiently detailed data. These gaps must be reported clearly. Where required, an authorized customer User must be able to establish the missing master data, opening information, operational details, or supporting references directly in CBMS using the receiving Module's normal validation and authorization controls. CBMS must not fabricate source facts or silently invent defaults that change business meaning.
7. **Granularity and traceability:** The imported level of detail must not exceed what the source actually contains. For example, an aggregate quantity of ten mobile phones does not provide ten individual device identities or IMEI values. CBMS may retain the accepted aggregate quantity where its Inventory rules permit it; where serialized tracking or IMEI capture is required for a subsequent process, the missing unit-level records must be entered and validated before that process can rely on them. No serial number, IMEI, batch, expiry, location, or other source fact may be fabricated.
8. **Different domain rules and accounting methods:** CBMS's approved domain rules remain authoritative after import. Source records maintained under a different accounting method, classification, workflow, or level of detail must be mapped only where reliable facts and an approved, traceable transformation are sufficient. For example, source single-entry records do not require CBMS to abandon its approved double-entry-by-default Accounting model. If the source facts are insufficient for a reliable conversion, the gap must be staged and resolved through an authorized process rather than disguised as a completed conversion.
9. **No migration of source customizations by default:** Customer-specific source-system fields, scripts, screens, workflows, reports, numbering schemes, configuration, and custom business rules are not automatically imported or recreated. Their business-relevant data may be mapped to CBMS concepts or captured through CBMS's governed configuration/customization mechanisms only where independently justified, supported, and authorized. The existence of a source customization does not create a CBMS requirement.
10. **Inventory and Warehouse applicability:** If the source system did not maintain Inventory, the customer may establish Products/Items and opening stock in CBMS through the applicable Product/Item and Inventory processes. If the source contains only aggregate stock or basic storage locations, CBMS must not invent serial-level data or advanced warehouse topology. Advanced Warehouse Management remains a separate CBMS applicability and adoption decision based on actual business needs, not on the structure of an external system.
11. **Outbound business continuity:** Offboarding export must provide the selected data held in CBMS that the customer/business is authorized to receive and needs to continue business, subject to authorization, legal retention, and data-protection rules. Depending on the agreed scope, this may include relevant master data, accepted opening/current balances, transactions, stock and tracking details, counterparty references, document references, and permitted supporting files. The exported content, mappings, record counts, exceptions, and provenance must be identified. No export format or destination compatibility may be promised unless the destination's documented and validated capabilities support it.
12. **Exchange safeguards:** Import and export must preserve source/CBMS identifiers, record ownership, effective dates, versions, provenance, and relationships where available. The process must include scope review, mapping, validation, duplicate handling, preview, exception reporting, authorization, acceptance or export confirmation, and reconciliation appropriate to the data. Retries must be duplicate-safe. Ongoing synchronization, bidirectional writes, and conflict resolution require separate explicit contracts; they are never implied by a one-time migration.
13. **Security and lifecycle:** Data exchange must follow Business/Tenant Data Isolation, Purpose limitation, explicit authority, Permission, approval where required, auditability, retention, and revocation rules. Export does not itself authorize deletion of CBMS records; archival and deletion remain separately governed.
14. **Separation from Service Provider migration:** Customer Business onboarding/offboarding to or from an external business system is distinct from Sub-Portal/Service Provider migration under Section 16. It must not change Business Identity, ownership, Tenant boundaries, Business Structure, or authority unless a separate approved process expressly governs that change.

## 6E. Inventory Management and Warehouse Management Boundaries

### 6E.1 Independent Module classification

**Inventory Management and Warehouse Management are separate independent Business Modules.** They cooperate through explicit Shared Domain Models and contracts but own different business responsibilities and authoritative records.

Inventory Management owns the authoritative Inventory Ledger, stock quantities, stock states, reservations/availability, inventory movement records, reconciliation, and inventory valuation. Warehouse Management owns warehouse facilities/layout, storage-location hierarchy, physical stock placement, Handling Unit placement, warehouse work/tasks, and physical warehouse execution.

Inventory Management may operate with simple storage-location/godown tracking without advanced Warehouse Management. Advanced WMS is optional where business complexity justifies detailed facility layout, rack/bin control, Handling Units, directed work, and operational execution. It is not mandatory for every Organization, Distributor, or Shop.

### 6E.2 Inventory Management responsibility

Inventory Management owns the authoritative business record of stock within its authorized Inventory Contexts. Its responsibilities include, where applicable:

- Stock ledger, quantities, balances, and valuation.
- Receipts, issues, transfers, returns, and adjustments.
- On-hand, available, reserved, blocked, damaged, quarantine, inspection, consignment, and other governed stock states.
- Batch/lot, serial-number, expiry, condition, and other tracked stock identities.
- Inventory ownership references and custody distinctions.
- Inventory valuation methods and calculations.
- Reservations and availability responses for authorized Sales, Purchase, POS, Warehouse, and other consumers.
- Reconciliation and acceptance of physical-count adjustments.
- Inventory history, traceability, and reporting.

Inventory consumes Product/Item references. It may own inventory-specific attributes, classifications, stock rules, the operational applicability of units and Product/Item-defined packaging configurations, batch/serial/expiry tracking, and stock conditions; it does not thereby own the canonical Product/Item or Trade Packaging definitions.

The Inventory Ledger is authoritative for accepted stock quantities and stock states. A warehouse task, physical count, Sales/Purchase order, POS transaction, or external message is evidence or a source instruction; it is not an authoritative inventory balance change until accepted under Inventory's validation and authorization rules.

### 6E.3 Warehouse Management responsibility

Warehouse Management is responsible for the physical and operational execution of goods within authorized facilities. Its responsibilities include, where applicable:

- Warehouse facilities and operating-model records.
- Facility layout and configurable location hierarchy.
- Storage areas/zones, storage types/sections, aisles, racks, shelves, levels, cabinets, bins, slots, docks, and staging locations.
- Handling Units such as pallets, cartons, totes, and containers.
- Receiving, unloading, inspection, putaway, replenishment, picking, packing, staging, loading, dispatch, returns handling, and physical internal transfers.
- Warehouse task templates, queues, priorities, work allocation, and execution policies.
- Physical stock placement and location-level handling records.
- Warehouse operator/task assignment and device-assisted execution.
- Cycle-count tasks and physical-count evidence.
- Capacity, utilization, location accuracy, task performance, and operational reports.

Warehouse Management owns the physical layout, warehouse location identity/hierarchy, Handling Unit position, Warehouse Work Task records, and physical execution evidence. It does not own core Product/Item definitions, the enterprise Inventory Ledger, stock valuation, Sales/Purchase Orders, Customer/Supplier relationships, payment execution, or Accounting records.

### 6E.4 Inventory versus Warehouse: authoritative boundary

1. **Inventory owns what stock exists and its accountable quantity/status.** It is authoritative for stock balances, stock movements, status, reservations/availability, inventory ownership references, and valuation.
2. **Warehouse owns where and how goods are physically handled.** It is authoritative for facility topology, storage positions, physical placement, Handling Unit position, work tasks, and execution evidence.
3. A location-level stock view may be derived from or reconciled against the Inventory Position Model, but Warehouse physical-placement records must not become a competing Inventory Ledger.
4. Where advanced Warehouse Management is enabled, Warehouse owns the Storage Location hierarchy and physical placement. Inventory owns quantity/status attributed to the relevant Warehouse Location reference.
5. Where advanced Warehouse Management is not enabled, Inventory may maintain simple Storage Location/Godown references and stock-by-location balances. This does not imply full WMS, bins, racks, Handling Units, or directed warehouse tasks.
6. A physical movement between bins/locations and an Inventory Stock Movement are related but distinct records. Warehouse records requested/actual physical work; Inventory records the authorized stock quantity/status/location transition.
7. A Warehouse task request is not proof of physical completion. Warehouse completion is execution evidence; Inventory applies the stock-ledger transition only after relevant Inventory validation, reconciliation, and authorization.
8. A physical count or discrepancy recorded by Warehouse is evidence/input for Inventory reconciliation. It does not independently authorize a stock adjustment.
9. Shared Inventory Position and Warehouse Location/Handling contracts must reconcile physical placement views with authoritative stock balances without duplicate stock ownership, quantities, or ledgers.
10. Both Modules must preserve source references, timestamps, actors/devices, quantities/units, stock owner/custodian distinctions, batch/serial/expiry data, source/destination locations, task/confirmation status, and exception history where applicable.

### 6E.5 Product/Item relationship

1. Product/Item Management, Inventory Management, and Warehouse Management are separate independent Business Modules with distinct authoritative responsibilities.
2. Product/Item Management owns Product Definitions, Product Variants, applicable product/variant attributes and classifications, product-level and variant-level catalogue identifiers, and Trade Packaging/Bundle definitions as specified in Section 6F.
3. Inventory owns stock-specific facts for a Product Variant or applicable trade unit, including quantities, status, valuation, reservations, batch/lot records, serial/instance traceability, expiry, and inventory-specific attributes and tracking operations. Product/Item Management may define product-side tracking characteristics or minimum requirements, but it does not own the Inventory Ledger or operational stock-traceability lifecycle.
4. Warehouse owns physical handling/storage constraints, warehouse placement, Handling Units, and operational handling rules associated with referenced products, variants, trade packages, and stock.
5. A Product/Item reference does not imply that the item is stocked, available, owned by a particular business, saleable, purchasable, or physically located in a particular Warehouse.
6. Product/Item responsibility must not be folded into Inventory or Warehouse merely because each needs product information. The independent module boundary and its consumer contracts are defined in Sections 6D and 6F.

### 6E.6 Warehouse facility: internal/external, operator, property, ownership, and custody

"Internal Warehouse" and "External Warehouse" must not be represented by one ambiguous flag. A Warehouse Facility relationship must separately identify, where applicable:

1. **Operational control/operator:** The business's own operation, an authorized third-party logistics/warehouse operator, a partner, supplier/customer, public warehouse provider, or another identified party.
2. **Physical/geographic relationship:** On the business's operating premises, on another site, off-site, at supplier/customer premises, or at a third-party logistics facility.
3. **Property/occupancy relationship:** Owned, leased, licensed, shared, public, partner-provided, or another authorized arrangement.
4. **Inventory ownership:** The Legal Identity or other eligible party that owns the goods.
5. **Physical custody:** The party currently storing, controlling, or handling the goods.
6. **Warehouse operational authority:** Which business and authorized Users may configure, view, assign, or execute work at the facility and for which stock scope.
7. **Service/contract relationship:** The agreement or permitted business relationship under which another party operates, stores, or handles goods, where relevant.

An Internal Warehouse does not necessarily mean the business owns the land/building. An External Warehouse does not mean the external operator owns the goods. A business may own inventory held at a third-party 3PL facility; supplier/customer-owned goods may also be held at a business-operated facility under an authorized custody or consignment arrangement.

Facility ownership, property/occupancy, operational control, Inventory ownership, physical custody, Service Provider association, and access permissions must never be inferred from one another. A third-party operator receives only explicitly authorized facility/task/stock data, not unrestricted access to the business's Inventory, Customer, Supplier, Accounting, HR, or Tenant data.

### 6E.7 Warehouse physical and logical location hierarchy

Warehouse layout must be configurable to the actual structure, scale, and operating complexity of each facility. CBMS must not force every facility to use every hierarchy level.

A supported conceptual hierarchy may include:

**Business Site → Warehouse Facility → Warehouse → Storage Area / Zone → Storage Type / Section → Aisle → Rack → Shelf / Level → Bin / Slot**

Additional optional locations may include receiving docks, dispatch docks, inspection areas, staging areas, bulk-floor areas, open yards, cold/controlled areas, picking areas, packing areas, and returns areas.

- **Business Site:** The wider operating site in which a facility may exist.
- **Warehouse Facility:** The physical or authorized third-party operating facility.
- **Warehouse:** The warehouse operating unit or logical warehouse within a facility, where needed.
- **Storage Area / Zone:** A physical or logical subdivision used for operational, environmental, security, turnover, or handling purposes.
- **Storage Type / Section:** An optional classification of storage areas/positions by characteristics, restrictions, or putaway/picking purpose.
- **Aisle:** A physical or logical access path between storage positions.
- **Rack:** A storage structure within which shelves or levels may be arranged.
- **Shelf / Level:** A defined horizontal or vertical storage subdivision.
- **Bin / Slot:** The smallest independently addressable storage position where bin-level control is enabled.
- **Dock / Staging Area:** A receiving, dispatch, inspection, or temporary holding area used for movement coordination.
- **Handling Unit:** A pallet, tote, carton, container, or similar carrier whose contents and movements may be tracked together.

A simple facility may use only Warehouse → Location. A small Shop may use only a stockroom or a few named locations. An advanced warehouse may use zones, aisles, racks, shelves, bins, Handling Units, capacity rules, and directed work. Optional levels and naming conventions are configurable subject to uniqueness, addressability, traceability, and stock integrity.

A Bin is an addressable storage position; it is not necessarily a physical container. The actual container/carrier may be represented as a Handling Unit.

### 6E.8 Racks, shelves, bins, Handling Units, and counters

1. Racks, shelves/levels, and bins/slots are distinct location elements. A rack may contain shelves/levels; each level may contain independently addressable bins where required.
2. The model must support storage positions that are not rack-based, such as bulk floor, open yard, tank, cage, cabinet, cold room, or other physical/logical storage areas.
3. A Handling Unit identifies a movable grouping/carrier of goods, such as a pallet, carton, tote, cage, or container. Its identity, contents, and movement history must not be confused with Product/Item, Inventory owner, or Storage Bin.
4. A **Warehouse Counter / Workstation** is an operational work point, such as receiving, inspection, picking/issue, packing, returns, dispatch, or material issue. It is not automatically a Storage Location or Bin.
5. A **POS Counter** or checkout terminal belongs to POS, not Warehouse Management. A Warehouse may reference a Shop/POS hand-off point where authorized without taking ownership of POS operations.
6. If goods are physically held or staged at a counter/workstation, the stock-holding position must be separately represented as a temporary or fixed Storage Location/Bin and linked to that workstation.
7. Counter/workstation configuration, task types, stock-holding behaviour, and device use must be applicable to the actual operation.

### 6E.9 Warehouse Work and execution lifecycle

Warehouse Management must support configurable warehouse work patterns appropriate to the business, including:

- Expected receipt, receiving, and unloading.
- Inspection and putaway.
- Replenishment.
- Picking and picking confirmation.
- Packing and Handling Unit formation.
- Staging and loading.
- Dispatch confirmation.
- Returns receiving and inspection.
- Internal location transfer.
- Cycle counting and physical inventory evidence.
- Exception handling for shortage, overage, wrong location, damage, mis-pick, failed task, or external-custody discrepancy.

Warehouse work may be triggered by Purchase, Sales, POS, Inventory, return, transfer, or authorized manual operation. The source Module owns the originating order or business transaction. Warehouse owns the execution Task; Inventory owns the accepted stock impact.

Warehouse task states may include requested, planned, assigned, in progress, partially completed, completed, cancelled, failed, or exception, as appropriate to task type. These are Warehouse operational states; they do not replace source order states or Inventory stock states.

Partial quantities, split Handling Units, authorized substitutions, retries, duplicate messages, delayed confirmations, and failed execution must be handled explicitly and traceably.

### 6E.10 Inventory–Warehouse Shared Models and execution contracts

Inventory and Warehouse must cooperate through explicit contracts:

**A. Inventory Position Model:** Inventory owns Product reference, stock owner where applicable, quantity, unit, status, batch/serial/expiry/condition, reservation, valuation, and accepted stock movement. A Warehouse Location reference may be attached where physical storage is tracked.

**B. Warehouse Location and Handling Contract:** Warehouse owns facility, warehouse, zone/area, Storage Type/Section, aisle, rack, shelf/level, bin/slot, dock/staging, Handling Unit placement, and operational task references. Inventory consumes permitted location references needed for stock-by-location integrity.

**C. Warehouse Execution Contract:** Communicates source request, stock/context references, requested physical operation, task identity, actor/device, expected and actual quantities/units, source/destination location, Handling Unit, completion evidence, exceptions, and acknowledgement/reconciliation state.

**D. Inventory Movement Contract:** Inventory records the accepted stock quantity/status/location effect linked to source transaction and warehouse execution evidence where required. It must preserve idempotency and prevent duplicate stock movements.

Contracts must define producer/consumer, ownership, data fields, permitted operations, status transitions, correlation/source IDs, versioning, retries, partial completion, failure, correction, and authorization.

### 6E.11 Relationships with other Business Modules

| Related Module | Its authoritative responsibility | Inventory/Warehouse relationship |
|---|---|---|
| Product/Item Management | Product identity, core descriptions, variants, attributes and classification | Inventory references products; Warehouse uses handling/storage attributes. |
| Purchase Management | Supplier order, commercial purchase lifecycle and original documents | Purchase provides expected-receipt facts; Warehouse receives/inspects goods; Inventory accepts stock and valuation facts. |
| Sales Management | Sales order, commercial sale and original documents | Sales requests availability/reservation; Inventory supplies stock status; Warehouse picks/packs/dispatches. |
| POS | Checkout and POS transaction capture | POS requests stock availability and provides sale facts; Inventory records stock effects; Warehouse may replenish or fulfil pickup. |
| Finance/Payment | Payment, collection, banking and settlement | Payment execution remains separate; custody or warehouse fees may be referenced through approved contracts. |
| Accounting Management | Financial ledgers, accounting treatment and financial statements | Inventory supplies approved valuation/accounting facts; Warehouse task completion alone does not post Accounting entries. |
| GST/Tax | Tax classification, applicability, determination, liability and statutory records | Tax facts come from GST/Tax; warehouse location does not itself determine GST registration or tax liability. |
| Human Resource Management | Employee and employment records | Warehouse tasks may be assigned to authorized Users/Employees; Employee and User Account remain distinct. |
| Payroll Management | Payroll calculations and authoritative payroll records | Permitted work/time facts may be supplied through authorized Human Resource Management and Payroll Management contracts; Warehouse does not own payroll calculations. |
| Asset Management | Physical asset custody, maintenance, assignment and operational lifecycle | Warehouse may provide location/handling references; warehouse bins and equipment are not automatically fixed-asset accounting records. |

### 6E.12 Simple storage versus advanced Warehouse Management

1. Inventory Management must support simple Storage Location/Godown tracking for businesses that do not need advanced WMS.
2. Advanced Warehouse Management adds facility layout, optional hierarchy levels, bin/rack/Handling Unit control, directed work, work queues, task execution, capacity, and detailed physical-placement capabilities.
3. A simple Inventory Storage Location does not automatically become a fully modelled Warehouse Management facility. Enabling advanced WMS requires governed activation/migration, explicit location hierarchy, stock reconciliation, and mapping of existing locations.
4. Where advanced WMS is not enabled, Inventory may maintain simple location identifiers and stock-by-location balances. These do not imply WMS task execution, bin-level placement, or Handling Unit tracking.
5. Where WMS is enabled, Warehouse owns location topology/physical placement; Inventory owns quantity and status attributed to those locations.
6. A business may use simple storage tracking in one context and advanced WMS in another where configuration and entitlements permit. The authoritative Inventory Ledger must remain coherent and must not fragment into duplicated balances.

### 6E.13 External Storage-Location Data Mapping

1. Storage-location information imported from an external system must be interpreted according to its verified source meaning, available detail, and the customer's business-continuity requirements.
2. A basic source location may be mapped to a CBMS Inventory Storage Location where that is the correct semantic equivalent. It must not automatically be represented as an advanced Warehouse Management facility.
3. A source hierarchy may be mapped to CBMS Warehouse Facility/location concepts only where the source details genuinely identify those physical or operational levels, the mapping is valid, and the customer has an applicable need for the corresponding CBMS Warehouse capability.
4. CBMS must not invent facilities, zones, racks, shelves, bins, capacities, Handling Units, warehouse tasks, physical movements, operator identities, or custody facts that are absent from the source or have not been independently verified.
5. The source system's storage model must not determine CBMS's Inventory or Warehouse architecture. Imported records must be routed to their authoritative CBMS domain and pass its validation, authorization, and reconciliation rules.

### 6E.14 Applicability, configuration, and governance across the Customer Business Architecture

1. Inventory Management and Warehouse Management may apply to eligible Organizations, Distributors, and Shops according to actual operations. Neither Module is automatically required at every structural level.
2. An Organization may operate central warehouses serving eligible operating contexts. A Distributor may operate warehouses, godowns, depots, or external 3PL facilities. A Shop may use a stockroom, simple locations, racks, shelves, bins, or advanced store-room operations where justified.
3. Applicability must be established through explicit Business Context, accountable Inventory owner, facility relationship, stock ownership/custody, and authorized inter-business contract. It must not be inferred from the Organization → Distributor/Shop hierarchy or Distributor–Shop Mapping.
4. Warehouse layout, optional hierarchy, storage types, rack/bin structures, Handling Unit types, counters/workstations, capacity rules, putaway/picking strategies, operating calendars, external-facility arrangements, inventory tracking dimensions, stock statuses, reservations, and applicable valuation methods must be configurable within governed limits.
5. Optional capabilities require explicit applicability, entitlement where relevant, authority, User Scope, and Permissions. Third-party operators receive only facility/task/stock data required for authorized work.
6. Configuration must be versioned/effective-dated where necessary and auditable. It must not permit one business to alter another business's facilities, inventory, stock ownership, or data boundary.

### 6E.15 History, reconciliation, and physical integrity

Inventory and Warehouse maintain distinct Domain Histories for their own records. Inventory History includes stock receipts/issues/transfers/adjustments, valuation-relevant changes, reservation/status transitions, and reconciliation. Warehouse History includes facility/layout changes, location changes, Handling Unit placement, task assignment/execution, physical counts, and operational exceptions. The comprehensive Audit Trail remains separate under Section 17A.

Physical counts, damaged/blocked/quarantined stock, missing goods, overages, short picks, wrong-bin placements, external-custody discrepancies, partial task completion, and uncompleted tasks must be explicit records or exceptions. They must not be silently corrected by overwriting previous states. Inventory adjustments require Inventory authority and validation; Warehouse preserves physical evidence and execution history.


## 6F. Product/Item Management, Product Identity, Variants, Identifiers, and Trade Packaging

### 6F.1 Independent Business Module and purpose

**Product/Item Management is an independent Business Module.** It owns the business responsibility for defining, classifying, identifying, governing, and maintaining the product/item catalogue and its lifecycle. The **Product/Item Reference Model** remains a Shared Domain Model and contract; it is not a second Business Module or a universal shared-write database.

Product/Item Management provides reliable canonical references to eligible consumers, including Sales, Purchase, POS, Inventory, Warehouse Management, and Asset Management. Each consumer owns its own source transactions and operational facts. A screen or workflow may coordinate several Modules, but it must not merge their ownership. Product/Item Management does not own sales orders/invoices, purchase orders/bills, POS transactions, customer/supplier relationships, Inventory quantities/valuation, Warehouse physical execution, Accounting entries, GST/Tax determinations, payment execution, or asset lifecycle merely because those domains use Product/Item references.

The model must accommodate physical goods, services, non-stock items, consumables, raw materials, components, configurable offerings, and future eligible item classes without forcing every business to use every capability. Applicability is explicit and governed.

### 6F.2 Canonical identity structure

CBMS must distinguish the following concepts:

1. **Product Definition (Product):** the common catalogue identity and shared characteristics.
2. **Product Variant:** a specific configured form of the Product that must be distinguished for an applicable commercial or operational purpose.
3. **Product/Item Instance:** an individual physical occurrence, represented separately only when the applicable tracking, operational, contractual, or legal requirement needs unit-level identity.
4. **Product Family / Group / Classification:** optional relationships used to organize or classify Products; they are not required identity parents.
5. **Trade Packaging Configuration:** an optional packaging/trade-unit definition associated with a Product Variant.
6. **Product Bundle / Kit:** a separately governed composition of Product Variants and/or trade units where the relevant business use requires it.

The conceptual relationship is:

- Optional Product Family, Group, Category, Collection, Brand Line, or other taxonomies may classify or group one or more Products through typed relationships. They do not create a compulsory Product parent-child tree.
- A Product Definition has one or more Product Variants. Where the Product has no meaningful variation, CBMS must support one standard/default Variant. The user experience may hide variant administration for such a simple Product, but any transaction or stock record that requires a concrete operational item must resolve to an explicit Variant-level reference.
- A Product Variant may have zero or more Trade Packaging Configurations and may be referenced by zero or more Product/Item Instances.
- Batch/Lot and serial/instance tracking are Inventory-owned operational traceability structures linked to the Product Variant. They are not extra Product hierarchy levels.
- A Product Bundle/Kit may compose several Product Variants or trade units according to a versioned composition rule.

A Product Definition, Product Variant, Product/Item Instance, package, lot, serial, component, and Handling Unit are different subjects. They must never be collapsed into one generic “Product” record or one untyped code field.

### 6F.3 Product Family, groups, taxonomies, and classifications

Product Family is optional. CBMS must not require every Product to belong to exactly one Family, nor require a Family to be the sole parent of a Product. A business may use one or more independent classification schemes for different purposes, such as product category, merchandise hierarchy, technical family, brand line, collection, season, department, regulatory class, or reporting group.

Each taxonomy must define its own scope, hierarchy rules, allowed membership cardinality, effective lifecycle, governance, and applicability. A Product may belong to multiple taxonomies where the relevant scheme permits it; a particular taxonomy may impose one primary classification where that business purpose requires it. Classification membership does not change Product identity, Product Variant identity, data ownership, pricing, stock, or Business Structure.

Product Family, Product Category, Brand, Manufacturer, Supplier, Customer, and Business Entity are distinct concepts. Manufacturer and brand-owner information must not be inferred from the supplier currently selling an item. HSN/SAC is a regulated tax-classification system, not a Product taxonomy or Product Identifier. A Product taxonomy answers a product-organization/reporting question; an HSN/SAC assignment answers a statutory goods/services classification question. Product/Item Management may reference the applicable HSN/SAC assignment for an eligible Variant but does not own or redefine the tax-classification registry or GST rate rules.

### 6F.4 Product Variant model and variant dimensions

A Product Variant represents a meaningfully distinguishable configured form. Variant dimensions may include, for example, colour, size, capacity, memory, storage, material, grade, style, configuration, voltage, power rating, model/version, finish, flavour, pack content, or other business-relevant characteristics. This list is illustrative and must not be hard-coded as a universal fixed set.

Each Product type/category or Product Definition may use an appropriate governed attribute/dimension schema. The schema may support required, optional, conditional, dependent, mutually exclusive, multi-value, and context-specific values. It must allow valid combinations to be defined explicitly; not every mathematical combination of values must be created as a valid Variant. A business may create only the combinations it actually offers, purchases, stocks, configures, or otherwise manages.

Only attributes that change the identity or separate handling of an operational offering should normally define a Variant. Descriptive facts that do not distinguish the item for the relevant business purpose should remain attributes rather than generating unnecessary Variants. Physical dimensions common to all Variants may remain Product-level attributes; they must not automatically create Variants.

CBMS must support at least these patterns where applicable:

- A simple Product with one standard/default Variant.
- A Product with pre-defined, separately selectable Variants.
- A Product with a constrained set of valid combinations, including combinations that are unavailable or prohibited.
- A configurable Product where some values are selected for an order or service instance and need not all be pre-created as permanent catalogue Variants.
- A Product or service with variants even where no Inventory record is required.
- A Product with variants that differ in purchaseability, saleability, stockability, traceability, or operational applicability.

The architecture must not create a permanent Variant for every theoretical combination. For configurable-to-order or made-to-order cases, the chosen configuration must be preserved in the relevant transaction/configuration snapshot; it becomes a separately stocked or permanently identified Variant only where the applicable lifecycle requires that identity.

### 6F.5 Product attributes, inheritance, and controlled customization

Product/Item attributes must be typed, governed, reusable, and applicable at the correct subject level. Attribute definitions may specify data type, unit of measure, allowed values, validation rules, precision, cardinality, language/localized label, sensitivity, effective dates, source/provenance, and applicability to Product, Variant, packaging, instance, or another supported subject.

For each attribute, the governing schema must expressly define one of the applicable behaviours, including:

- Common Product-level value inherited by Variants and locked against lower-level override.
- Product-level default inherited by Variants with an authorized Variant-level override.
- Attribute required or maintained only at Variant level.
- Attribute applicable only to an individual package, lot, instance, component, or other subject.
- Derived/calculated value whose source and recalculation policy are explicit.
- Not applicable to the selected Product type or business context.

Inheritance and override behaviour must be explicit per attribute; it must not be inferred merely because two records are related. A Variant override must not silently change the Product Definition or sibling Variants. Changes to a Product-level default must not silently rewrite historical transactions, existing instance records, or previously accepted stock facts.

Authorized businesses may define permitted custom attributes, product templates, variant dimensions, validation rules, categories, labels, and workflows through the Configuration Management governance of Section 10. Main Portal may establish mandatory attribute schemas, controlled vocabularies, reserved identifier types, or validation boundaries where interoperability, legal compliance, security, or data integrity requires them. Lower levels may extend or override only where the applicable authority and Permission expressly allow it. Custom fields must not silently redefine an established core field or the semantics of an external standard.

### 6F.6 Product codes, identifiers, namespaces, and uniqueness

A Product or Variant may have multiple identifiers for different purposes and issued by different parties. CBMS must therefore use a typed identifier model rather than assuming one universal Product Code, one SKU, or one barcode.

Supported identifier types may include, where applicable:

- Immutable CBMS internal record identifiers.
- Business-defined Product Codes and Item Codes.
- Business/catalogue-scoped SKUs (Stock Keeping Units).
- POS/retail PLUs and other operational lookup codes.
- Manufacturer model numbers and Manufacturer Part Numbers (MPN).
- Supplier/vendor item codes and customer part numbers.
- GS1 GTINs and other applicable GS1 identification keys.
- ISBNs, industry-specific identifiers, regulatory/product-registration identifiers, and other governed external identifiers where relevant.
- External marketplace, distributor, procurement, or legacy-system item references.

This list is extensible and is not an instruction to implement every identifier type. An identifier's name does not determine its subject level or uniqueness scope; its registered type definition does.

The following rules apply:

1. The CBMS internal record identifier is distinct from every business or external identifier. It is not a substitute for a Product Code, SKU, GTIN, serial number, or barcode.
2. A Product Code may identify a Product Definition, while an Item Code or SKU may identify a Product Variant or another configured trade unit. The actual subject level must be declared by its identifier type and catalogue policy.
3. SKU is not a universal global Product identity. It is normally meaningful within the issuing business/catalogue or other declared namespace. Two businesses may legitimately use the same SKU for different items; the same item may have different SKUs in different authorized catalogues.
4. Product Code and SKU are distinct identifier types even where a business chooses to use the same character value for both. CBMS must not infer equivalence from matching text.
5. Manufacturer, supplier, customer, and external-system codes must retain the identity of the issuer and source context. A supplier's item code must not be treated as a manufacturer code or CBMS SKU without an explicit, verified mapping.
6. A GTIN identifies a GS1 trade item under GS1 rules; it is not an arbitrary CBMS-generated Product Code. CBMS must preserve its complete value and leading zeroes, validate it under the applicable standard, and record its allocator/provenance where available. CBMS must not invent, fabricate, or allocate a GS1 identifier without the required GS1 licensing and allocation authority.
7. A GTIN is not automatically required for every Product, Variant, service, inventory item, or business. Its applicability depends on the trade item and the relevant supply-chain/sector requirements.
8. The same Product Variant may have multiple valid identifiers, such as an internal SKU, a manufacturer code, a supplier code, and a GTIN. A Product may also have a distinct Product Code in addition to Variant-level identifiers.
9. The same identifier value may appear under different identifier types or namespaces where their rules permit it. Uniqueness must be enforced within the identifier type's declared scope: for example, global, issuer-wide, manufacturer-wide, business/catalogue, external-system/account, or a defined combination of subject and namespace.
10. Each identifier type must define whether its value is case-sensitive, whether whitespace/separators are significant, allowed character set and length, checksum or validation algorithm, normalization and comparison rules, reuse prohibition or permitted reuse interval, and whether an identifier may be historical, temporary, or reassigned.
11. Identifier values must be stored and handled as strings where their semantics are code-like. Leading zeroes, significant letters, punctuation, and case must not be lost by numeric conversion or unsafe normalization.
12. Where a type permits multiple identifiers for one subject, CBMS may distinguish a primary identifier for a particular business purpose from secondary identifiers and aliases. “Primary” is purpose/context-specific and does not make other identifiers invalid.
13. A retired or replaced identifier must retain its historical association and status. It must not be silently reassigned to an unrelated Product or Variant contrary to the identifier type's reuse rules.
14. Identifier validation, collision handling, duplicate resolution, and manual override must be governed and auditable. A matching code alone is not sufficient proof that two records represent the same Product.
15. HSN/SAC, product category, tax rate, descriptive model name, and free-text search label must not be treated as a Product identifier unless a separately defined, authoritative scheme explicitly gives that value an identification role.

An identifier record should be able to preserve, as applicable, identifier type, value, namespace, issuer/allocator, subject type and subject reference, scope, purpose, source, verification status, validity period, lifecycle status, provenance, and any applicable check/validation outcome. This is a logical contract, not a prescribed database schema.

### 6F.7 Barcode, QR, RFID, NFC, and scan resolution

A Barcode/Data Carrier is not synonymous with the identifier that it carries. CBMS must distinguish:

- The identifier scheme/type and identifier value.
- The Data Carrier or symbology used to represent the value.
- The encoded payload, which may contain one identifier or several structured identifiers/attributes.
- The label/marking profile and the physical object or package on which the carrier is placed.

CBMS must not assume that every barcode contains a SKU, that every Product has a barcode, that every barcode value is globally unique, or that the symbology determines the business meaning of the scanned data. Examples of carriers/symbologies include EAN-13, EAN-8, UPC-A, UPC-E, Code 128, GS1-128, ITF-14, GS1 DataBar, GS1 DataMatrix, GS1 QR Code, QR Code, RFID, and NFC. This is an extensible set; the applicability and supported scanners/devices are governed separately.

A single Product/Variant/package/instance may have multiple carriers or labels for different uses. A carrier may encode more than one value, such as a trade-item identifier together with batch/lot, serial, manufacture date, expiry date, quantity, or other allowed attributes. Scan processing must identify the symbology and applicable encoding/profile, parse the payload, resolve each typed value to the correct subject and context, validate the values, and reject or route ambiguous/unknown payloads for authorized resolution. It must not treat an arbitrary scanned string as a valid Product automatically.

Where GS1 Application Identifiers are used, their defined data semantics and format rules must be preserved; the same AI value must not be repurposed for a CBMS-specific meaning. GS1 Data Carriers, GS1 Application Identifiers, and non-GS1 carrier formats may coexist through registered profiles. Non-GS1 product codes and barcodes must remain supported where permitted by the business use case and device capability.

Each standards-based profile must identify the standards body, standard and release/version, applicable ratified change notifications or amendments, relevant market/sector/application scope, effective date, supported identifier keys/AIs, data carriers, and parsing/validation rules. A newly ratified change notification does not silently rewrite the interpretation of historical labels, identifiers, or accepted transactions. Standards changes must be adopted through a versioned profile and governed compatibility/migration process. CBMS must distinguish the latest published standard release from ratified changes announced for a future release; it must not treat an unpublished future consolidated edition as already published.

Printing, scanning, barcode generation, RFID/NFC encoding, and device interaction are shared technical capabilities or client/device integrations. They do not take ownership of Product/Item identity or stock/warehouse transactions. A scanned identifier does not itself authorize a stock movement, sale, purchase, adjustment, or other transaction. Product labels, printed materials, and outbound communications must also comply with the existing absolute no-URL rule in Section 15 and invariant 64: a QR/Data Carrier must not be used to send or expose a URL-resolving action where that rule applies.

### 6F.8 Physical instances, component identifiers, batch/lot, and serial tracking

A Product Variant may represent many physically identical units. The Variant is the repeatable configuration; the individual unit is an Instance. CBMS must not force an individual instance record for every quantity-based item. A business may track stock by aggregate quantity where the use case and applicable requirements permit it.

Where individual traceability is required, an individual Product/Item Instance must be represented and associated with the relevant Product Variant, and its inventory/asset lifecycle must be owned by the appropriate Business Module. Examples include serial-tracked electronics, individually controlled equipment, regulated medical devices, or other items where a unique-unit history is necessary.

A Product/Variant may have an applicable tracking profile that states the tracking characteristics or minimum requirements for downstream operations. Inventory Management owns the authoritative operational tracking policy and records for stock, including batch/lot, serial, expiry, condition, and their relationship to accepted stock movements. The Product/Item profile is a product-side constraint/reference, not an Inventory Ledger or a substitute for Inventory's policy. A business-context-specific Inventory policy may impose stricter tracking where authorized, but must not reduce an applicable legal, regulatory, contractual, manufacturer, or already-accepted traceability requirement.

Supported tracking patterns may include:

- Quantity-only tracking, where no individual unit or batch identity is required.
- Batch/Lot tracking, where a group of units shares a traceability identity.
- Individual serial tracking, where each controlled unit requires a distinct serial/instance reference.
- Batch/Lot plus serial tracking, where each instance is associated with a batch/lot.
- Expiry, best-before, manufacture date, production source, or other traceability attributes at the level required by the product and applicable domain policy.
- Other industry-specific or future tracking profiles introduced through governed extension.

A serial number identifies an individual unit or component within its declared issuer/type/namespace and uniqueness scope. It is not a Product Variant attribute and must not be stored as if every unit had the same serial. A serial value may not be globally unique across all manufacturers or identifier types; the identifier definition must determine its scope and validation. The association must retain Product Variant, issuing party, identifier type, value, and instance/component subject so that the same alphanumeric serial issued by different manufacturers does not create a false collision.

One physical unit may carry multiple identifiers, for example a manufacturer serial number, one or more IMEI values, an internal asset tag, a supplier reference, or another unit-level code. These values must be represented as distinct typed identifiers linked to the same Unit Instance or to the correct subcomponent/interface. An IMEI, MAC address, component serial, or other interface/component identifier must not automatically be treated as the identifier of the complete device if it identifies a narrower subject. The model must support parent-unit/component relationships and multiple identifiers per unit without collapsing the identifiers into one serial-number field.

Batch/Lot records may contain many units and may be linked to individual serial-tracked instances. A serial-tracked instance may also belong to a batch. Lot and serial are complementary, not mutually exclusive alternatives. Batch/Lot identity and stock lifecycle remain Inventory-owned. Where an item is also an operational fixed asset, Asset Management owns the asset's assignment, maintenance, depreciation/asset lifecycle, and related facts; it may reference the Product/Item Instance and identifiers without taking ownership of Inventory stock balances. Warranty Management is outside the currently approved product scope and must not be implied by serial capture alone.

### 6F.9 Units of measure, packaging, and trade-unit hierarchy

Product identity, Unit of Measure, Trade Packaging Configuration, and Warehouse Handling Unit must remain distinct.

The shared Unit of Measure and Packaging Reference Model provides governed units and conversions. Inventory, Sales, Purchase, and Warehouse apply them under their own domain rules and precision. The Product/Item catalogue may provide default/recommended units and packaging references, but it does not override a consuming Module's authoritative quantity, valuation, or transaction rules.

A Product Variant may be represented in more than one permitted unit of measure for purchasing, stocking, selling, or handling. Conversions must be explicit, dimensionally valid, and sufficiently precise. A conversion may be Variant-specific or context-specific where the physical/commercial facts require it. Variable-measure items such as goods traded by actual weight, length, area, volume, or another measured quantity must preserve the relevant actual measure; CBMS must not assume that every package contains an invariant integer number of pieces.

A pack of 10 pieces, box of 50, or carton of 500 may be represented as a Trade Packaging Configuration associated with the underlying Product Variant, with its own pack code/identifier and GTIN where applicable. A package level may be separately saleable, purchasable, orderable, or stockable where the business requires it. Each independently traded packaging level must be identified and validated according to the relevant identification standard and allocator's rules; CBMS must not assume that the individual unit's identifier can be reused for every outer pack. Stock quantities and conversions must avoid double-counting the same physical contents across pieces, boxes, cartons, and other levels.

Packaging is not automatically a Variant. If a packaging change materially changes the Product's defining configuration or trade identity, it may require a new Variant or another distinct Product/trade-unit identity under the applicable policy. If it only changes the permitted pack quantity or trade packaging level, a Trade Packaging Configuration is normally the more accurate representation. The decision must be explicit and preserve separate identifiers where required.

A Warehouse Handling Unit (such as a movable pallet, tote, container, or transport carton) is an operational logistics carrier whose contents and physical movements are managed by Warehouse Management. It is not automatically a predefined retail Trade Packaging Configuration. One Handling Unit may contain multiple Products/Variants or packages, and its contents may change through authorized warehouse work.

### 6F.10 Bundles, kits, components, and product relationships

CBMS must distinguish at least the following use patterns where applicable:

- A **physical fixed bundle/kit** has a defined, fixed composition and is physically combined or assembled. Where it is independently traded or stocked as one unit, it must have an appropriate Product/Variant or separately identified Trade Unit representation and an explicit component composition.
- A **virtual bundle/offer** groups separately identified Products/Variants for a commercial offer but is not itself a physical stocked item. Its fulfilment and stock effects are recorded against the component items by the owning transaction and Inventory contracts.
- A **configurable/dynamic bundle** permits specified component choices or substitutions under a governed composition rule. The selected composition must be preserved for the relevant transaction/fulfilment instance.
- A **kit** may be a set of parts supplied together, a group prepared for one task, or an assembled product. Its meaning and inventory/warehouse treatment must be declared; the term alone does not determine stock or manufacturing behaviour.

Product/Item Management owns the catalogue-level definition and approved component relationships where applicable. Purchase, Sales, POS, Inventory, Warehouse, and any future Manufacturing/Production Module own their respective transaction, stock, physical execution, and production records. A product composition reference is not automatically a manufacturing Bill of Materials or a production order.

The Product/Item relationship model should support typed, optionally effective-dated relationships where useful, such as component-of, contains, accessory-for, compatible-with, substitute-for, replacement-for, successor-of, supersedes, or used-with. Each relationship type must define direction, subject levels, cardinality, applicability, validation, effective period, and whether it is informational or operationally enforceable. A compatibility or replacement link must not silently authorize substitution, change historical transactions, or alter the original Product/Variant identity.

### 6F.11 Commercial applicability, prices, and tax boundary

A Product Definition or Variant may be marked as applicable for sale, purchase, stocking, consumption, service delivery, or another supported business purpose. These are independently governed applicability capabilities; the existence of a Product record does not automatically enable every purpose. Applicability may vary by business context, channel, location, effective date, and authorized business policy.

Product/Item Management defines the item that a commercial or operational record refers to. Product Variant is the normal reference subject for product-specific commercial prices and goods tax classification. Where the applicable rules permit a Product-level default to cover several Variants, that inheritance must be explicit, validated, and versioned; it must not be assumed merely because Variants share a Product Definition.

Product/Item Management owns catalogue-level declared price records that are intrinsic to, or declared for, the Product/Variant/Trade Packaging Configuration, including legally applicable MRP, Manufacturer Suggested Retail Price / RRP, and required unit-sale-price declarations where the relevant packaged-commodity rules apply. Such declarations must preserve issuer/source, applicable package and declaration version, validity, and history. MRP, RRP/MSRP, and actual Selling Price are distinct.

Product/Item Management does not own every price or commercial amount associated with the item. Sales owns selling Price Lists, sales conditions, and sales transaction-price facts; Purchase owns supplier quotation/agreement and purchase transaction-price facts; Inventory owns inventory cost and valuation records; Accounting owns accounting records and postings; GST/Tax owns the HSN/SAC Code Registry, tax-classification assignments, GST rate applicability rules, tax determination, liability, and statutory records. Product/Variant records retain explicit references to applicable classification assignments; they must not embed or independently redefine HSN/SAC master codes or GST rates as ordinary Product attributes. A Product/Variant reference is not itself a price, discount, landed cost, inventory valuation, or accounting value.

The complete cross-domain Price Reference, Price Determination, tax-basis, price-history, and transaction-snapshot rules are defined in Sections 6G and 6H. The Product Variant to HSN/SAC assignment relationship and GST rate determination boundary are defined in Section 6H.

### 6F.12 Catalogue ownership, publication, sharing, and tenant isolation

Every Product Definition, Variant, classification, identifier set, and catalogue customization must have an explicit owning Business Context or an explicitly governed platform reference-data owner. Product/Item Management is responsible for catalogue ownership metadata and sharing contracts; being a Service Provider or having a Distributor–Shop Mapping does not automatically confer ownership of, or access to, another business's Product catalogue.

A business may maintain its own catalogue, use an authorized published catalogue, or combine its own items with externally sourced catalogue references. Catalogue publication and consumption must be explicit, permission-controlled, purpose-limited, revocable, and governed by source-of-truth, version, update, and conflict-resolution rules. A Main Portal or Sub-Portal reference catalogue may be offered only under an authorized publication/service model; a Sub-Portal does not become the owner of a customer's catalogue merely because it provides the service.

Where an Organization makes catalogue defaults available to its Distributor/Shop children, the relationship, inherited data, permitted local additions, override rights, and update behaviour must be explicitly configured under Sections 7 and 10. Structural parentage alone does not create unrestricted catalogue access or edit permission. Child-specific customizations must not mutate the parent's Product definitions or another child's values.

A local business code, identifier alias, descriptive override, or permitted attribute customization must remain scoped to its owning context. It must not rewrite the source Product or another business's catalogue. Cross-Tenant catalogue data sharing must not bypass strict Business/Tenant Data Isolation. A separately authorized published reference may be consumed through a governed read/replication contract; it does not create shared write access or merge ownership.

If an external Product record is imported as a new locally owned catalogue record, CBMS must preserve its source system, source identifier, mapping, import provenance, and any source version available. It must not silently assume that similarly named Products from different systems or businesses are identical. A deliberate merge or mapping must be validated and auditable.

### 6F.13 Lifecycle, versioning, change, and history

Product Definition, Product Variant, identifiers, packaging configurations, bundles/compositions, and classification memberships must have separately governed lifecycle states and effective dates as required by their purpose. A Product may remain active while one Variant is discontinued; a Variant may stop being offered while existing inventory, returns, service, audit, or historical transaction references remain valid.

A discontinued, blocked, superseded, or inactive catalogue item must not be deleted or silently repurposed in a way that breaks historical references. The applicable consuming Modules define whether new transactions are blocked, existing stock may still be sold/issued, returns are allowed, or a replacement is required. Replacement/supersession creates an explicit relationship; it does not rewrite old transactions or automatically transfer stock.

Changes to Product/Variant attributes must preserve the definition that applied at the time of an accepted transaction, stock movement, or individually tracked event. Where the consuming Module needs an immutable description/configuration snapshot, it must capture it through its own source-document or history contract. Product/Item Management maintains its own Domain History for catalogue changes; the comprehensive Audit Trail remains separate under Section 17A. History must distinguish who changed a value, which context and source owned it, when it was effective, when it was recorded, and whether the change was a correction, replacement, or new version.

Identifier changes, retirements, external remappings, merges, and reassignments must preserve provenance and historical association. A new GTIN or other standards-governed identifier must be allocated only under the applicable issuing authority's rules. Product similarity, a new image/name, a packaging change, or a supplier import must not trigger automatic identifier reuse or merge.

### 6F.14 External data exchange and interoperability

The Product/Item Reference Model must be vendor-neutral and independent of any one accounting, ERP, POS, marketplace, warehouse, or inventory product. External system structures and customizations do not define CBMS's canonical Product, Variant, package, identifier, tracking, or bundle model.

External imports may include Product/Variant records, identifiers, barcodes, attributes, dimensions, units, packaging, manufacturer/supplier references, classification, and available provenance. Each receiving domain must validate and accept only the data within its ownership boundary. Missing or ambiguous variant distinctions, barcodes, serials, packaging conversions, or ownership must be identified and resolved by authorized data entry or a documented mapping; CBMS must never invent identifiers, serials, unit-level identities, conversion factors, or product facts.

Exports/offboarding must preserve identifiers with their types/namespaces, Product/Variant relationships, packaging and unit conversions, relevant classifications, effective versions, source mappings, and traceability data within the authorized data scope. Export does not promise that an external application will support or reproduce CBMS's complete data model or configuration. Interoperability contracts must follow Section 6D.8 and the approved External-System Onboarding and Customer Offboarding rules.

### 6F.15 Configurability, extensibility, and mandatory integrity controls

Product/Item Management must be designed against the full architecture-wide doctrine in Sections 2.6, 10, and 18. Subject to Main Portal governance and Stable Core, it must support controlled variation in:

- Product types, catalogue templates, attribute definitions, value dictionaries, labels, and applicable taxonomies.
- Variant dimensions, allowed values, dependencies, valid combinations, and configurable-to-order patterns.
- Product Codes, SKU policies, identifier types, namespaces, validation, uniqueness scope, and purpose-specific primary identifier choices.
- Barcode/Data Carrier symbologies, parser/encoding profiles, versioned standards profiles/change notifications, supported device capabilities, and label profiles.
- Sale, purchase, stock, service, and other applicability rules.
- Product/Variant tracking characteristics and Inventory tracking-policy references.
- Packaging levels, units, conversions, trade-unit identification, and bundle composition.
- Lifecycle rules, approvals, publication, authorized local additions, permitted overrides, and change workflows.

Configuration must be versioned, scoped, auditable, and applied only to eligible contexts. It must not make every possible feature mandatory or add needless complexity to simple businesses. A Shop managing only a small number of quantity-based items must not be forced to configure product-family hierarchies, serial tracking, advanced packaging, or Warehouse functionality. A regulated or traceability-intensive business must be able to enable the necessary stronger controls without changing the core model.

The following are mandatory Stable Core/integrity boundaries and are not ordinary business-level override options:

1. Strict Business/Tenant Data Isolation and authorized access.
2. Immutable CBMS record identity and preservation of historical references.
3. Explicit identifier type, issuer/namespace, subject level, and uniqueness scope; no assumption that one code or barcode identifies every level.
4. Preservation of significant identifier characters and leading zeroes.
5. No fabricated or unauthorized GS1 or other externally governed identifiers.
6. No cross-context catalogue access, edits, or overrides without explicit authorization and publication/sharing contract.
7. No silent mutation of another Product, Variant, business catalogue, accepted stock fact, or historical transaction.
8. Inventory and Warehouse ownership boundaries in Sections 6D and 6E.
9. Legal, regulatory, contractual, and other higher-authority tracking/identification requirements must not be weakened by lower-level configuration.
10. All changes, imports, identifier resolution, merges, overrides, and lifecycle transitions must preserve required Domain History and Audit Trail separation.

Flexibility must come from a clear stable identity model plus governed extensions, not from untyped fields, ambiguous code reuse, uncontrolled variant proliferation, unrestricted tenant sharing, or domain-boundary violations.




## 6G. Pricing, Price References, Price Determination, and Price History

### 6G.1 Purpose and architectural classification

CBMS must support multiple kinds of prices and commercial amounts without reducing them to one generic Product price field or merging the authoritative responsibilities of Product/Item Management, Sales, Purchase, Inventory, GST/Tax, and Accounting.

The **Price Reference and Price Determination Contract** is a Shared Domain Model/contract. Reusable price lookup, condition evaluation, calculation, and resolution capabilities may be provided as shared capabilities where appropriate. Their existence does not establish a separate Pricing Business Module or create one universal authoritative Price Master. Each Price Record remains owned by the Business Module responsible for the business meaning and lifecycle of that price.

Price applicability, effective dates, price conditions, approval, visibility, and override rules must follow the architecture-wide principles in Sections 2.6, 6A, 10, 17A, and 18. A common price interface or calculation service must never take ownership of another Module's source record.

### 6G.2 Price categories and authoritative ownership

The following Price Types and ownership rules are established:

| Price Type / Amount | Authoritative owner | Required distinction |
|---|---|---|
| Legally applicable Maximum Retail Price (MRP) | Product/Item Management | Declared maximum retail price for covered packaged commodities; subject to applicable Legal Metrology law and declaration source. |
| Manufacturer Suggested Retail Price / Recommended Retail Price (MSRP/RRP) | Product/Item Management | Manufacturer/brand-owner commercial recommendation; not automatically a statutory MRP ceiling. |
| Other manufacturer/importer/brand-owner declared or list price | Product/Item Management | Sourced declaration/reference, not automatically the actual price charged by a seller. |
| Legally required unit-sale-price declaration | Product/Item Management catalogue/package declaration | Maintained where the applicable packaged-commodity rules require it; it is distinct from the actual transaction price per unit. |
| Base/List/Retail/Wholesale/Dealer/Distributor Selling Price | Sales | Governed selling Price Lists and sales applicability conditions. |
| Customer-specific, customer-group, contract, channel, location, quantity-break, or promotional Selling Price | Sales | Sales-owned Price Records and Price Conditions; accepted transaction values remain on the Sales/POS source transaction. |
| Supplier quotation, supplier Price List, negotiated purchase reference, or Purchase Agreement Price | Purchase | Supplier and agreement-specific commercial terms; accepted Purchase transactions retain their own actual values. |
| Actual Purchase Price | Purchase | The accepted price recorded in the relevant purchase transaction/document; it is not a reusable universal cost field. |
| Landed/Acquisition Cost and Inventory valuation cost | Inventory | Inventory-owned cost formation, allocation, costing method, and valuation records. |
| Standard/Planned Cost or other Inventory cost reference | Inventory | Governed cost reference within the Inventory domain; not the actual supplier transaction price. |
| Last/average purchase-price references | Derived from authorized Purchase data, under the relevant consuming/reporting domain contract | Calculated values with defined context and methodology; not manually maintained as an unrelated authoritative price master. |
| Tax amount, tax rate, tax classification, and statutory tax determination | GST/Tax | Tax remains independently determined by the authoritative Tax domain and applicable law; it is not owned by the Price List or Price Record. |
| Accounting value and accounting posting | Accounting | Resulting accounting interpretation and records; not the source of Sales/Purchase price facts or Inventory cost methodology. |

The phrase **Original Price** is ambiguous and must not be used as a universal Price Type or a single field for purchase cost, list price, MRP, or historical price. The actual business meaning must be represented by an explicit Price Type.

POS consumes the applicable Sales pricing contract and owns its accepted POS transaction facts; it must not create a competing authoritative sales Price List. A future Pricing Business Module is not established by this Section. Any future proposal to change module classification requires separate project-owner approval.

### 6G.3 Price subject and relationship to Product, Variant, and packaging

A Price Record must explicitly identify the subject to which it applies. Permitted subjects may include Product Definition, Product Variant, Trade Packaging Configuration, or another eligible subject expressly supported by the owner domain.

Product Variant is the normal subject for a price that applies to the configured item itself. Trade Packaging Configuration is the preferred subject when the amount is specific to a pack, box, case, carton, or other separately identified trade unit. Product-level prices may be used only where the owner domain's explicit rule makes the price valid across all eligible Variants or where it is a declared default with controlled inheritance.

A Price Record must identify the quantity basis and unit/packaging basis to which its amount refers. For example, price per piece, kilogram, litre, metre, pack, box, or carton must not be ambiguous. Variable-measure goods must preserve the applicable measured quantity and unit. A package price must not be interpreted as a per-piece price without an explicit conversion rule.

Where one declared price applies to a specific package revision, label/declaration version, batch/lot, or effective period, that association must be recorded where necessary to establish which declaration applies to the physical goods. CBMS must not force per-unit price records when a package-level or batch-level reference provides sufficient traceability. MRP applicability and subject selection must follow the applicable Legal Metrology requirements; CBMS must not assume that every Product or Variant requires an MRP.

### 6G.4 Price Lists, Price Conditions, applicability, and selection

Sales and Purchase must be able to maintain multiple independently governed Price Lists appropriate to their purposes. Examples include retail, wholesale, dealer, distributor, customer-specific, customer-group, contract, channel, supplier-specific, negotiated-agreement, and quantity-break prices. These are examples, not mandatory Price Lists for every business.

A Price List or Price Record may have explicit conditions for:
- Owning Organization, Distributor, Shop, or other eligible Business Context.
- Customer, customer group, supplier, supplier group, agreement, or contract.
- Sales/Purchase channel, POS context, location, or fulfilment context.
- Product, Product Variant, Trade Packaging Configuration, unit of measure, and quantity range.
- Effective date/time, expiry, season, promotion, or other time-bound commercial rule.
- Currency, which remains INR only under the approved Global Business Settings.
- Tax basis where relevant.
- Any additional governed business condition or applicability dimension.

Not every condition must be mandatory or supported for every Price Type. The owner domain must explicitly define which dimensions are valid, optional, required, mutually exclusive, or inapplicable. An absent condition must not accidentally broaden access or applicability beyond the owning business context.

Several Price Lists or Conditions may qualify for the same transaction. Their priority, combination/exclusivity, replacement, stacking, fallback, and conflict behaviour must be deterministic and governed by the owner domain. The system must not silently choose an arbitrary price when applicable records conflict or required information is missing. It must return a clear conflict, exception, or authorized resolution path.

Discounts, promotional reductions, surcharges, rebates, and other adjustments must remain distinct Price Conditions or transaction adjustments, as appropriate. They must not destructively rewrite the underlying list/base Price Record. Whether and how an adjustment affects taxable value is determined by GST/Tax under applicable law, not inferred solely from its label in a Price List.

### 6G.5 Time validity, versioning, and price changes

Price Records and Price Conditions must support effective-dated changes. A new price may be prepared in advance, approved, and scheduled to become effective at a future date/time. The end of one price's validity and the start of its successor must be explicit. Where overlapping validity is deliberately permitted, its priority and selection rules must be explicit; accidental conflicting overlaps must be detected.

The price model must distinguish:
1. **Effective Time:** when the price or condition is valid in the business world.
2. **Recorded Time:** when CBMS recorded the price or change.
3. **Approval/Publication Time:** when the relevant authorization or publication made it eligible for use, where that lifecycle applies.

A Price Record change must create a new version or a traceable superseding record. The previous approved value and its scope must remain retrievable. A correction must preserve the original record and identify the correction reason, actor, approver where applicable, and relationship to the corrected/superseding record. Backdated changes must not silently alter completed transactions or conceal when CBMS learned/recorded the change.

Price Records must have an explicit lifecycle appropriate to their owner domain, such as draft, submitted, approved, scheduled, active, suspended, expired, withdrawn, or superseded. These are conceptual states; an owner domain may use a governed subset or additional states. An unapproved/draft/suspended Price Record must not be used as an active price merely because its date range includes the current date.

### 6G.6 Tax-inclusive and tax-exclusive price basis

Where relevant, every Price Record must be able to state whether its amount is:
- **Tax Inclusive:** the stated amount includes the applicable indirect tax components represented by that price basis.
- **Tax Exclusive:** the stated amount is before the applicable indirect tax components, which are determined and added where legally applicable.
- **Not Stated / Not Applicable:** permitted only where the Price Type and business use legitimately allow the basis not to be specified or no tax-inclusive/exclusive representation applies.

Tax basis is part of the Price Record's meaning; it is not a User display preference. A User interface must not silently switch an authoritative inclusive amount to an exclusive amount or vice versa without a defined, authorized calculation and clear presentation.

This Section does not define, own, or store the applicable GST rate, HSN/SAC classification, tax category, tax applicability, Input Tax Credit entitlement, place-of-supply decision, or statutory tax liability. Those remain with the GST/Tax domain and applicable law, under Section 6H. A Price Record's tax basis must be consumed by GST/Tax through an explicit contract when a transaction is evaluated. A shared price calculation capability must not calculate or override statutory tax.

Purchase Price Records should normally default to Tax Exclusive for ordinary supplier price references because the commercial purchase price is generally maintained before GST. This is a default, not an assumption about every source document: an imported quotation, accepted purchase transaction, supplier invoice, or other source value may explicitly be Tax Inclusive or Tax Exclusive and must preserve the actual source basis. Sales Price Records may be Tax Inclusive or Tax Exclusive according to their declared commercial purpose and business policy. The basis must be explicit on each applicable Price Record and accepted transaction; a module-level default must never silently replace a source-declared basis.

Where a supply value is stated inclusive of GST, the relevant tax component must be extracted using the applicable statutory valuation rule, including CGST Rules Rule 35 where it applies. Tax-exclusive values must have tax determined separately by GST/Tax. The applicable transaction may also require additional statutory valuation adjustments or rules; inclusive/exclusive arithmetic alone does not replace GST valuation law.

### 6G.7 MRP, RRP/MSRP, and packaged-commodity declarations

MRP, RRP/MSRP, Selling Price, and unit-sale-price declarations are distinct.

For pre-packaged commodities covered by the Legal Metrology (Packaged Commodities) Rules, the declared Retail Sale Price/MRP is the maximum price at which the covered packaged commodity may be sold to the consumer and is declared inclusive of all applicable taxes. A retailer must not charge a covered packaged commodity above its applicable MRP. A lower actual Selling Price, discount, or promotion may be used where otherwise lawful; the MRP is not itself the transaction Selling Price. MRP must not be treated as a universal requirement or statutory ceiling for every service, loose good, non-covered package, or exempt category; applicability and exclusions must follow the current law and authoritative guidance.

Product/Item Management must preserve, where applicable:
- The declared MRP amount and INR currency.
- The identified Product Variant and relevant Trade Packaging Configuration/package level.
- The manufacturer, packer, importer, brand owner, or other responsible declaring party and source evidence, as applicable.
- The declaration/label version, effective/recorded dates, and applicable batch/lot or package revision references where required for traceability.
- The applicable Legal Metrology applicability/verification status and any permitted revised declaration or sticker history.
- Unit-sale-price declarations where legally required, including their declared measurement basis and applicable rounding/format requirements.

A manufacturer's suggested retail price or RRP/MSRP is a different commercial declaration. It must not be labelled MRP or enforced as the statutory MRP ceiling merely because it is a suggested/list price. Similarly, an MRP update must not overwrite the old package declaration; the original and revised declarations and their validity/traceability must remain available. Any permitted sticker, revised declaration, or correction must be handled only as allowed by applicable law.

CBMS must use a versioned, maintainable Legal Metrology compliance profile for relevant declaration requirements. A legal applicability status must not be fabricated from a product name or category alone. The relevant business data, package facts, and legal rule version must be sufficiently established before CBMS treats a declaration as verified.

### 6G.8 Price Determination, override, approval, and security

The domain owning a Price Record owns the authoritative Price Determination rules for its purpose. A reusable shared capability may execute those rules through a versioned contract, but it must receive explicit business context, subject, counterparty/channel, quantity/unit, effective time, and any other required inputs. It must return the selected Price Record/Condition references, version, amount, tax basis, calculation explanation, and any exception/conflict.

The owner domain must configure a deterministic priority and fallback policy. Examples include a contract-specific price taking precedence over a customer-group list, or a time-bound promotional condition applying only within its approved scope. Such examples do not establish one universal priority order for all domains.

An authorized User may be permitted to override a determined price only within explicit authority and policy. An override must record the original determined price, final entered/accepted price, reason, actor, timestamp, approval outcome/reference where required, and the affected transaction/context. Permission to override one Price Type or business context does not grant permission to modify another. Approval does not create missing action Permission.

Purchase cost, supplier agreement, margin, and Inventory valuation information may be commercially sensitive. Access must be independently permission-controlled by Price Type, owning domain, business context, purpose, and User scope. Sales/POS Users must not automatically see Purchase Cost or margin details merely because they can view or sell a Product.

Price List sharing, publication, inheritance, and local overrides across Organization, Distributor, and Shop contexts must be explicit and follow Sections 7 and 10. Structural parentage, Service Provider association, or Distributor–Shop Mapping alone does not grant access to another business's prices. Cross-Tenant price sharing must preserve strict Business/Tenant Data Isolation and must never create unrestricted shared-write authority.

### 6G.9 Purchase prices, cost formation, and historical transaction snapshots

Supplier quotation price, purchase agreement price, accepted purchase order price, supplier invoice price, acquisition/landed cost, and Inventory valuation are distinct values and events.

Purchase Management owns supplier quotations, purchase agreements, purchase orders, invoices, and accepted purchase transaction-price facts. A quotation or agreement reference does not prove that the goods were purchased at that amount. The accepted purchase transaction records its actual values and their source references.

Inventory Management owns its cost formation, allocation, costing policy, and stock valuation. Landed/Acquisition Cost may include relevant purchase and directly attributable cost components under the applicable Inventory policy; it must not be substituted automatically for the supplier invoice unit price. Standard or planned cost is a reference/policy value, not proof of actual acquisition price.

Last Purchase Price and Average Purchase Price are derived references. Their calculation must define the accountable Business Context, Product Variant/packaging and unit basis, supplier inclusion/exclusion, quantity/returns/charges treatment, time range, and source data. These derived values must be reproducible and must not be manually overwritten as though they were original transaction facts.

Whenever Sales, POS, or Purchase accepts a transaction, the source transaction must preserve an immutable Price Snapshot for its accepted line/value facts. It must capture as applicable the subject, selected Price Record and Price Condition versions, quantity and unit/packaging basis, base/selected price, discounts/surcharges, override details, tax basis, linked Tax Determination Snapshot/reference, final accepted line amount, currency, effective time, and provenance. The associated tax snapshot must preserve the HSN/SAC code and classification-assignment version where applicable, the selected GST Rate Applicability Rule and version, statutory notification/source reference, applicable component rates and tax amounts, and relevant determination context as defined in Section 6H. A later change to any Product, Price List, Price Condition, MRP, HSN/SAC assignment, GST rate rule, or Price Record must not silently rewrite that completed transaction's historical snapshot.

Corrections, credit/debit notes, returns, post-supply discounts, and other adjustments must be represented through the owning transaction domain's authorized correction/adjustment lifecycle. They must not be implemented by editing an old Price Snapshot or overwriting a historical transaction price.

### 6G.10 Configurability, domain independence, and integrity

Pricing must be designed against the complete architecture-wide doctrine: scalability, configurability, extensibility, customization, controlled override, applicability, business-specific variation, maintainability, and operability.

The responsible domains must be able, where applicable, to configure:
- Price Types and their permitted subject levels.
- Multiple Price Lists and independent business-purpose lists.
- Business, customer, supplier, contract, channel, location, quantity, UOM, and time applicability.
- Price Conditions, quantity breaks, discount/surcharge behaviour, priority, exclusivity, and combination policies.
- Tax basis for applicable Price Types, without making the Price Record authoritative for tax rates/classification.
- Effective-date scheduling, version lifecycle, approval requirements, and controlled overrides.
- Local price lists, publication, inheritance, sharing, and revocation within explicit authority.
- Price visibility and sensitive-data permissions.

Not every business must use every Price Type, list, condition, package level, or approval workflow. A simple Shop may maintain one uncomplicated selling list and a small number of Product declared prices. A distributor or complex business may use multiple customer/supplier lists, quantity breaks, contracts, and scheduled prices. Both use the same governed concepts without separate product forks.

The following rules are mandatory:
1. Price Records remain owned by their authoritative domain; the Shared Price Reference/Determination Contract does not create a universal price owner.
2. A single generic Original Price field must not replace distinct Price Types.
3. Product, Variant, and Trade Packaging references must not be confused with Price Records.
4. MRP is distinct from RRP/MSRP, Selling Price, and transaction value.
5. Applicable MRP declarations must comply with the relevant Legal Metrology rules; they are inclusive of all taxes where the law requires and cannot be exceeded for covered packaged retail commodities.
6. Tax Inclusive/Exclusive is a Price Tax Basis, not a tax-rate or HSN/SAC master and not a tax determination.
7. Sales, Purchase, Inventory, GST/Tax, and Accounting retain their independent responsibilities and source records.
8. Price changes must preserve prior versions, Effective Time, Recorded Time, source, reason, actor, and approval evidence where applicable.
9. Accepted transaction Price Snapshots are immutable; later price changes cannot rewrite completed commercial transactions.
10. Cost and margin data must be protected by explicit least-privilege permissions.
11. Price List inheritance or sharing must be explicitly authorized and must not bypass Tenant/Data Isolation.
12. Price selection, conflict handling, rounding, and adjustment behaviour must be deterministic and auditable.
13. All monetary records operate in INR under the approved India-only/INR-only Global Business Settings; no lower-level setting may introduce another currency.



## 6H. HSN/SAC Classification, GST Rate Applicability, and Tax Determination

### 6H.1 Purpose and responsibility boundaries

CBMS must manage tax classification, GST rate rules, and transaction tax determination as related but distinct responsibilities and records. The following must not be reduced to one HSN/SAC text field or one GST percentage stored on a Product/Variant:

1. The official HSN/SAC Code Registry.
2. The effective-dated HSN/SAC Classification Assignment connecting an eligible goods/service subject to a code.
3. GST Rate Applicability Rules and their statutory conditions, sources, and effective versions.
4. GST Tax Determination for a particular supply/transaction context.
5. The immutable Tax Determination Snapshot preserved by an accepted transaction.

The GST/Tax domain is the authoritative owner of the HSN/SAC Code Registry, classification-assignment rules, GST Rate Applicability Rules, tax determination, and its statutory tax records. This establishes a domain responsibility and ownership boundary; it does not, by itself, finalize whether GST/Tax must be one separate Business Module or how it must be packaged/deployed. Any such Module Catalogue classification remains subject to the approved Business Module criteria and a separately finalized decision.

Product/Item Management owns Product/Variant identity, specifications, and applicable product attributes. It must reference the relevant HSN/SAC Classification Assignment for a goods Variant without owning or redefining the tax code or rate. A Price Record owns only its declared Price Type and Price Tax Basis. Sales, Purchase, POS, Inventory, and Accounting consume tax references or results through explicit contracts and retain their own authoritative transaction, stock, cost, or accounting records.

### 6H.2 HSN/SAC Code Registry and mandatory minimum length

The GST/Tax domain must maintain a governed HSN/SAC Code Registry. Each code record must identify, as applicable:

- Code Type: HSN for goods or SAC for services.
- The exact full official code value and its digit length.
- The official description and applicable classification/tariff hierarchy.
- The issuing/statutory authority and authoritative source/reference.
- The classification/tariff edition or source version and applicable effective period.
- Current status, supersession or retirement reference, and provenance.
- Any official explanatory notes, exclusions, or source metadata required to interpret the code.

HSN and SAC are distinct code systems for their respective supply subjects. A service classification must not be treated as a goods HSN merely because the service is sold through a Product catalogue. The code value must be stored as a string, not as a numeric amount, so significant characters and leading zeroes are preserved.

**CBMS's mandatory minimum code length is six digits.** Every HSN/SAC code assigned to a CBMS goods Variant or service supply subject, selected for CBMS GST Tax Determination, or maintained as an assignable CBMS code must contain at least six digits. A four-digit, two-digit, or other shorter code must not be accepted as an assignable HSN/SAC code in CBMS. This six-digit minimum is a non-configurable, non-customizable, non-overridable Stable Core integrity rule. No business, User, Service Provider, configuration, import, integration, or lower-level policy may reduce it.

The minimum-length rule does not authorize CBMS to fabricate a longer code. A valid eight-digit or other longer official code must be preserved in its exact full form. CBMS must not truncate the last digits of a valid longer code to create a shorter code, append zeroes, pad a code, or invent a code/description that is not an officially valid classification. Where no valid official code of at least six digits can be established for the relevant subject, the assignment must remain unresolved and be routed for authorized tax-classification review; the system must not guess or silently substitute a shorter code.

The six-digit minimum is an internal CBMS Stable Core requirement and must not be represented as a universal statement of the minimum digit count required by every GST reporting circumstance. The applicable statutory reporting, invoice, e-invoice, e-way bill, and filing requirements must be independently checked against the current law and portal rules. Such legal verification must not weaken the CBMS internal assignment invariant or justify truncating an official code.

### 6H.3 Variant and service classification assignments

For goods, Product Variant is the normal and primary subject to which the applicable HSN/SAC Classification Assignment is linked. The assignment must reference a specific Registry code/version; it must not copy the code as an uncontrolled free-text value. It must preserve the owning Business Context, source/evidence, classification rationale or relevant product facts where required, effective time, recorded time, status, actor, and approval/review reference where applicable.

A Product Definition-level default may be used only where the GST/Tax domain's governed rule explicitly establishes that the classification applies to all eligible Variants under that Product. A Variant-level classification must take precedence where its composition, material, function, processing, use, specification, packaging condition, or another legally relevant characteristic changes the classification or applicable treatment. Inheritance must be explicit, validated, effective-dated, and auditable; similarity of Product names or category alone is not sufficient evidence.

Where classification can legitimately vary by a legally relevant supply context or condition, the model may preserve multiple scoped/effective assignments or a governed conditional classification rule. There must be one unambiguous applicable result for a given determination context. Conflicting or incomplete assignments must produce an explicit exception, not an arbitrary selection.

For services, SAC must be assigned to the eligible Service Offering or other authoritative service/supply subject defined by the responsible service domain. CBMS must not force a SAC code onto an unrelated physical-goods Variant, nor force every service into a goods Product hierarchy. The relevant source domain supplies the service reference; GST/Tax owns the code assignment and tax interpretation.

HSN/SAC Classification Assignment is not a Product Attribute, Product Family, Product Category, SKU, GTIN, PLU, Product Code, or barcode. A Product taxonomy may coexist with a tax classification, but the two answer different questions and have separate owners, rules, and histories.

### 6H.4 GST Rate Applicability Rules and effective-dated rate management

GST Rate management must be separate from HSN/SAC Code Registry management. An HSN/SAC code is a classification reference; it is not itself a permanent GST rate. CBMS must not assume a one-to-one, one-rate-for-ever relationship between one code and one GST rate.

A GST Rate Applicability Rule must be able to represent the legally relevant tariff/code scope, goods/service description, required product or supply characteristics, conditions, exclusions, exemptions or other statutory treatments, rate components, effective dates, statutory source, publication/notification references, and the rule version. As applicable, rate components may include CGST, SGST/UTGST, IGST, Compensation Cess, or another legally applicable component. The model must preserve the statutory distinction between nil-rated, exempt, zero-rated, non-taxable, and other treatments; it must not collapse legally different treatments into an unexplained numeric zero.

A rate rule may apply to a specific full tariff item, sub-heading, heading, chapter, service heading, or other legally defined scope. Where an official schedule associates a code/heading with a description, condition, package status, or exception, those qualifications are part of the rule and must be retained. The same code or tariff scope may therefore participate in more than one rate rule where the official schedule distinguishes goods descriptions or conditions. Code-only matching is insufficient where the law requires additional facts.

Rate Rules must be effective-dated and versioned. CBMS must preserve the date from which a rule legally applies, its publication/notification date and source, the date CBMS recorded/imported it, and its approval/validation status for use. A future notified rate change may be loaded and scheduled without prematurely changing the active determination. A superseded, withdrawn, or corrected rule remains historically retrievable. A late-recorded or backdated notification must not silently rewrite accepted transactions.

The applicability and priority of rate rules must be deterministic. Where multiple rules appear to match, the Tax domain must resolve them through their legally defined scope and specificity. If the available facts do not establish one valid rule, CBMS must report an exception and must not choose a convenient or lowest/highest rate automatically.

### 6H.5 GST Tax Determination and price interaction

GST Tax Determination must consume the relevant HSN/SAC Classification Assignment and GST Rate Applicability Rule through explicit versioned references. It must also evaluate the transaction/supply facts required by applicable law, which may include the nature and description of the supply, relevant product/service characteristics, statutory conditions or exemptions, time-of-supply/effective legal timing, transaction type, place of supply, intra-State/inter-State treatment, applicable GST Registration context, taxable-value rules, discounts or other statutory adjustments, and Price Tax Basis. This list is illustrative and does not replace the applicable law.

The same Product Variant and its classification reference may be used in different transactions, but the resulting tax determination may differ where the lawful transaction context or effective rule differs. The HSN/SAC code alone must never be treated as the complete transaction tax calculation.

Tax Determination must return or preserve the resolved classification and assignment reference, selected rate rule/version, applicable component rates, taxable value, tax components and amounts, statutory treatment, relevant legal source, effective time, and an explanation/provenance sufficient to reproduce and audit the result. Missing classification, incomplete conditions, conflicting rules, invalid code length, or insufficient transaction facts must be surfaced as an exception; CBMS must not fabricate or infer a tax rate from a Product name, prior transaction, supplier record, or display value.

The GST/Tax domain applies the Price Tax Basis established by the relevant Price Record or transaction source. Purchase price references should normally be tax-exclusive, but the actual source quotation, purchase order, invoice, or accepted transaction must state and preserve its real basis. Sales Price Records may be tax-inclusive or tax-exclusive. Inclusive-price extraction and exclusive-price tax addition must follow the applicable statutory valuation provisions and the Price Architecture in Section 6G; no generic arithmetic formula replaces statutory valuation rules. Purchase input-tax credit eligibility and Inventory cost treatment remain separate legal/domain determinations and must not be inferred solely from the Purchase Price Tax Basis.

### 6H.6 Classification and rate history

The following History record sets must be separately maintained within the GST/Tax domain:

1. **HSN/SAC Registry History:** creation, official-source updates, description changes, hierarchy/version changes, correction, supersession, retirement, and validity changes for a code record.
2. **Product/Service Tax Classification Assignment History:** assignment, reassignment, effective-date change, scope change, review, correction, approval, and supersession linking a goods Variant or service/supply subject to an HSN/SAC code.
3. **GST Rate Rule History:** creation/import, statutory notification, rate/component/condition changes, future scheduling, activation, correction, supersession, withdrawal, and expiry of a GST Rate Applicability Rule.

Each History must preserve the prior version and relevant code/rule references, source notification or official evidence, effective time, recorded time, publication/approval time where applicable, reason, actor, and approver. A code or rule correction must not delete the historical record that was previously treated as valid. The Domain History record sets remain distinct from the comprehensive Audit Trail under Section 17A.

### 6H.7 Immutable transaction Tax Determination Snapshot

An accepted Sales, POS, or Purchase transaction that requires GST treatment must preserve the Tax Determination Snapshot applicable to its accepted supply/line. As applicable, it must contain:

- The Product Variant or service/supply subject reference.
- The complete HSN/SAC code, Code Type, official description/source version, and Classification Assignment reference/version.
- The selected GST Rate Applicability Rule, rule version, statutory notification/source reference, and effective date.
- The relevant classification/rate conditions and determination context.
- The applicable Price Record/Price Snapshot reference and Tax Inclusive/Exclusive basis.
- Taxable value, applicable tax treatment, component rates, component amounts, rounding outcome, and accepted line/transaction totals.
- Source/provenance, determination timestamp, and any authorized override/correction reference.

The originating transaction domain owns the accepted transaction and its immutable snapshot. GST/Tax owns the source classification/rate rules and the tax determination record. A later change to a Product Variant, HSN/SAC Registry, classification assignment, GST rate rule, tax configuration, or Price Record must not silently recalculate or rewrite an already accepted transaction. Any correction, debit/credit note, return, or other adjustment must follow the owning transaction domain's authorized lifecycle and preserve its link to the original snapshot.

### 6H.8 Governance, security, configurability, and integrity

The HSN/SAC Registry and GST Rate Applicability Rules must be maintained from authoritative statutory sources, including relevant CBIC notifications/schedules and official GSTN/CBIC code directories or guidance, as applicable. Imported reference data must preserve source, source version, import time, effective time, validation result, and approval/publication status. External feeds or vendor-supplied tax tables are not authoritative merely because they are available or current-looking. A source update must not automatically reclassify existing Product Variants or silently replace a Tax Determination Rule without governed validation and effective-date handling.

The GST/Tax domain may configure legally permitted rate conditions, applicability dimensions, review/approval workflows, publication timing, jurisdictional/business context, and authorized maintenance operations. Those options must remain bounded by the statutory source and Main Portal governance. The six-digit minimum code-length rule is not configurable or overridable. Tenant-specific tax contexts, registrations, access, and permissions must remain isolated and purpose-limited.

The architecture must support different businesses and supply contexts without forcing every business to use every code, rate rule, tax condition, service classification, or workflow. It must also support future statutory changes through versioned reference data and explicit contracts without changing the stable meaning of Product/Variant identity, price records, or historical transactions.

## 7. Business Authority Scope

### 7.1 Meaning and separation

Business Authority Scope defines where a business-level authority may be exercised or made available for assignment. It does not, by itself, grant any User access or specify which actions a User may perform.

The architecture must distinguish:

- **Business Available Authority Scope:** the entities or business areas eligible to be governed by the relevant business-level authority and from which User scope may be assigned.
- **User Assigned Authority Scope:** the specific entities or business areas explicitly assigned to an individual User within a valid User–Business association.
- **Permissions:** the actions that the User may perform within the assigned scope.

These are separate controls and must be evaluated independently.

### 7.2 Main Portal scope

Main Portal's authority scope extends across the entire CBMS Ecosystem without subordinate-imposed restriction. It covers all Sub-Portals, Organizations, Distributors, Shops, and applicable business/service contexts within CBMS.

No Sub-Portal, Organization, Distributor, Shop, User, or Role may narrow or constrain Main Portal's supreme authority scope.

### 7.3 Sub-Portal scope

A Sub-Portal's business/service-provider authority scope extends to the businesses and operational entities associated with and served within its authorized Sub-Portal domain. This includes the relevant Organizations, their Distributor and Shop entities, and other business contexts expressly associated with that domain, subject to Main Portal governance.

This provider-level scope does not transfer ownership to the Sub-Portal and does not automatically grant every Sub-Portal User access to every associated entity or record. Each Sub-Portal User must have an explicit valid User–Business association, User Assigned Authority Scope, and required Permissions, subject to purpose limitation and Data Isolation.

### 7.4 Organization scope

An Organization's Business Available Authority Scope may include its own business context, its direct structural Distributor and Shop children, and other contexts only under explicit Main Portal-governed authority rules. Ownership and Common Ownership are never eligibility inputs for Business Available Authority Scope.

A Distributor–Shop Mapping does not expand an Organization's authority scope through a Distributor to a Shop belonging to another Organization. Business Available Authority Scope and User Assigned Authority Scope remain independent of Ownership.

### 7.5 Distributor scope

A Distributor's Business Available Authority Scope always includes its own business context. Any additional scope requires an explicit non-Ownership-based Main Portal-governed rule. Mapping and Common Ownership do not create scope, delegation, or access.

### 7.6 Shop scope

A Shop's own business scope includes its own Business Identity and business context. Its Ownership and data boundary remain independent. Mapping permits only expressly authorized relationship interactions.

### 7.7 Scope relationships do not transfer ownership

Business Available Authority Scope, User Assigned Authority Scope, structural relationships, and Business Relationships do not transfer Ownership or create Ownership Links. Ownership never determines scope or authorization.

### 7.8 Business availability does not grant User access

A business having an entity within its Business Available Authority Scope does not mean every User associated with that business may access the entity. A User receives access only to the scope explicitly assigned to that User, and only within a valid User–Business association and the applicable Permissions.

### 7.9 Explicit User scope assignment

User Assigned Authority Scope must be explicit. It may be assigned to one entity, selected multiple entities, or the full Business Available Authority Scope. A partial assignment may deliberately omit otherwise available entities. Where supported by the governing assignment rules, explicit exclusions may further narrow a selected scope.

A User's organizational level, title, Role, Owner identity, User–Business association, or access to one entity does not automatically grant access to all entities available to that business. Full available scope must be an intentional, authorized assignment.

A newly eligible or newly associated entity must not silently become accessible to existing Users. Future-entity inclusion is permitted only when an explicit, authorized assignment rule clearly defines that behaviour; otherwise a new or changed scope requires an explicit assignment.

### 7.10 Authorization checks

An action may be authorized only when all applicable conditions are satisfied:

1. Main Portal governance and Stable Core constraints permit the access.
2. The target entity is within the relevant Business Available Authority Scope.
3. The User has a valid User–Business association for the target context.
4. The target entity is within that User's explicitly assigned User Assigned Authority Scope.
5. The User has the required action Permission in the applicable business context.
6. Any required approval and other mandatory controls have been satisfied.

Failure of any required condition means the action must be denied. A Business Relationship may permit a narrowly defined interaction, but it cannot bypass these checks or expand access beyond its explicit purpose.

## 8. Delegated Authority

### 8.1 General rule

Authority may be delegated only downward, only within the delegator's own authority, and only to a permitted recipient. A delegate cannot receive more authority than the delegator is entitled to assign.

### 8.2 Required dimensions

Every Delegated Authority grant is defined by all five dimensions:

| Dimension | Required meaning |
|---|---|
| **Who** | The recipient of the delegated authority: an eligible business, user, role, or other explicitly authorized subject. |
| **What** | The category or type of authority/actions being granted. |
| **Where** | The business entities, locations, or scope in which the grant may be used. |
| **Limits** | Quantitative, qualitative, operational, or policy constraints placed on the grant. |
| **Duration** | The period for which the grant is valid, including its effective validity boundary. |

### 8.3 Delegation constraints

- A grant must be explicit and sufficiently specific to identify its recipient, actions, scope, limits, and duration.
- No implied or assumed authority exists beyond the grant.
- A delegate cannot expand the grant or create higher-level platform authority for itself.
- Main Portal may modify, restrict, suspend, withdraw, or revoke subordinate delegated authority.
- Delegation and its changes must be auditable.
- Delegated authority does not transfer business ownership or merge data boundaries.


### 8.4 Delegation Types and Authority Architecture

CBMS supports two distinct logical Delegation types through one central Delegation Management Mechanism: Operational Delegation and Administrative Delegation. Operational Delegation may provide a bounded positive grant for an existing eligible Permission; a recipient need not hold the identical Permission through a separate Role or direct grant when valid Operational Delegation provides it. Administrative Delegation provides only the explicitly delegated eligible management capability and does not automatically authorize the recipient to personally use the Business Permissions managed. Neither type creates the other.

Operational Delegation requires current independently held eligible operation authority, valid delegation and grant authority, an eligible recipient, exact authorized context, and applicable Scope and limits. Administrative Delegation requires independently held eligible management capability, valid authority to delegate it, explicit managed-Permission boundaries, and applicable grant-management authority. The issuer need not personally use every managed Permission merely because the issuer holds separately approved management authority. No Permission or capability is automatically delegatable. Delegation cannot expand issuer authority or create authority outside approved limits.

Every Delegation explicitly identifies Who, What, Where, Limits, and Duration, and preserves stable identity, Delegation Type, original issuer, and independently held Source Authority provenance. Delegation-specific boundaries supplement, and do not replace, User Scope, Business Available Authority Scope, or valid associations. Operational Delegation participates in Central Effective Grant Resolution as a bounded positive source. Administrative Delegation is evaluated as a bounded management capability under Central Authorization. Every use rechecks Source Authority, Grant Authority, recipient eligibility, Account and Entity Context, association, Scope, Permission applicability/status, Delegation eligibility, duration, limits, contextual/security conditions, and restoration controls. Delegation cannot bypass Direct Deny, Clearance, Approval, Entitlement, Emergency Freeze, or Stable Core restrictions and does not automatically create Roles, direct grants, Clearance, or expanded Scope.

### 8.5 Delegation Eligibility Catalogue

CBMS has one independent central logical Delegation Eligibility Catalogue referencing stable Permission identities and explicitly defined management capabilities without duplicating Permission definitions. Operational and Administrative eligibility are separate. Unregistered or prohibited items are nondelegatable by default. Eligibility definitions and semantic changes are development-controlled; runtime reclassification cannot make a prohibited item delegatable. Eligibility is separate from Permission Category, Active status, and Assignability and may impose Entity, operation, Scope, duration, and other restrictions. Administrative eligibility identifies the management capability and permitted managed-Permission boundary. Catalogue eligibility grants no authority. Normal does not automatically mean delegatable and Sensitive does not automatically mean nondelegatable. Eligibility changes require integrated review of existing Delegations, pending requests, affected grant sources, and enforcement points. Removing eligibility makes affected Delegated Authority ineffective without changing Permission identity, Category, ordinary Role grants, direct grants, or history. Restoring eligibility does not silently restore blocked Delegations; restoration rules apply. SSOT, audit, provenance, and historical integrity remain mandatory. No physical table or service is mandated.

### 8.6 Delegation Jurisdiction, Redelegation and Chains

Delegation is permitted only between explicitly eligible issuers and recipients under an approved governing authority relationship. Downward authority is not limited solely to Structural Entity Hierarchy. Eligible same-Entity User-to-User Delegation and explicitly authorized Parent–Child management jurisdiction are supported. Main Portal, Provider, and Customer Account Contexts, Organization-specific Customer Accounts, Organization governance over Distributor/Shop, exact Scope, and tenant boundaries remain independent. Structural hierarchy alone, Service Provider relationship, Mapping, Legal/Common Ownership, Main Portal Account Context alone, Role names, and Administrative Designation alone do not create delegation authority. A Provider cannot delegate Customer internal authority merely because it serves that Customer; Distributor and Shop do not create Account Contexts.

Operational and Administrative Delegated Authority cannot be redelegated. Multi-level chains are prohibited. A Delegated Authority source cannot create another Delegation. A recipient may independently issue a new Delegation only with independently held eligible authority and valid delegation/grant authority. Independent and delegated authority cannot be merged into an amplified ceiling; no runtime Redelegatable override exists. Ordinary Permission assignment, Role assignment, Template operations, bulk writers, and indirect paths cannot circumvent this prohibition. Recipients cannot increase delegated Scope, Permissions, limits, or duration. Central Effective Grant Resolution distinguishes independent and delegated provenance, validates exact independent Source Authority during creation, modification, restoration, and final execution, and applies these restrictions across API, services, jobs, clients, bulk writers, and alternate paths.

### 8.7 Delegation Lifecycle and Conditional Restoration

Every Delegation requires explicit Start Time and End Time. Unlimited or permanent Delegation is prohibited. Main Portal may establish central defaults and maximums; eligible Entities may establish stricter limits. Development-controlled duration restrictions cannot be weakened through runtime configuration. No numeric default or maximum is approved here. UTC, ISO 8601, Asia/Kolkata presentation, and timestamp standards apply. Suspension and temporary ineffectiveness do not pause or extend expiry; expiry occurs at the validity boundary independently of background jobs.

Lifecycle State and Current Effective Delegated Authority are independent. An Active Delegation may be fully effective, partially effective, or ineffective under current conditions. No extra lifecycle state represents ineffectiveness or pending restoration. Loss or reduction of Source Authority blocks affected authority immediately and preserves unrelated currently eligible authority where possible; one ineffective Permission–Target–Limit combination does not automatically revoke all others.

| Cause of ineffectiveness | Restoration behavior |
|---|---|
| Temporary target Entity suspension | Effective again when all current conditions permit |
| Temporary ordinary business/contextual condition | Effective again when the condition and all other requirements permit |
| Global Permission emergency freeze | Preserve approved Main Portal reactivation and current authorization rules |
| Issuer Account locked or suspended | Explicit Restoration Review required |
| Recipient Account locked or suspended | Explicit Restoration Review required |
| Independent source Permission removed | Explicit Restoration Review required |
| Source Grant Authority removed | Explicit Restoration Review required |
| Issuer or recipient Scope reduced | Explicit Restoration Review for affected authority |
| Delegation Eligibility removed | Explicit Restoration Review if eligibility later returns |
| Explicit Delegation suspension | Authorized Resume Operation required |
| Expired | No restoration |
| Revoked | No restoration |
| Terminated | No restoration |

Permission-freeze restoration does not override independent Restoration Review. Temporary contextual restriction is distinct from explicitly revoked authority. Returning source authority, eligibility, or Scope does not automatically clear required review. Durable evidence must enforce review despite later restoration. The original Source Authority must not be silently substituted. An explicitly authorized Restoration Review may validate and record an eligible alternative independently held Source Authority while preserving the original historical provenance. The alternative must satisfy current independent authority, grant authority, applicability, eligibility, Scope, limits, remaining validity, and other applicable security requirements. Delegated Authority cannot be used as a replacement source, and no replacement may bypass the prohibition of redelegation or automatically expand the original Delegation. Restoration requires current eligibility, authority, Scope, limits, duration, catalogue status, and security checks.

Authorized issuers and governing authorities may suspend or revoke within current jurisdiction. Recipients may relinquish through an authorized operation. Permanent recipient relinquishment results in Revoked status and is not a separate lifecycle state. Recipient relinquishment is distinct from administrative revocation: the recorded responsible actor and reason identify the relinquishment or revocation, with effective time recorded through the existing audit mechanism. In both cases, the original Delegation identity, Source Authority provenance, and relevant audit history remain preserved; a relinquished Delegation cannot be restored. Expiry, Revocation, and Termination are final. Permanent loss of an essential Account or underlying relationship terminates the affected Delegation; later eligibility requires a new identity. Nonterminal modification is versioned: Permission removal, Scope narrowing, and shortening are restrictions; addition, expansion, and extension are access expansions. Current authority and configured approval apply where required, without a universal approval floor. Delegation Type, original issuer, and recipient cannot change in place. Expired, revoked, or terminated Delegations cannot revive.

An independently valid ordinary Permission grant completed through Administrative Delegation retains its own lifecycle; Delegation expiry, suspension, or revocation does not automatically revoke such valid ordinary grants. Each retains dependencies, limits, security restrictions, and provenance. Delegation-dependent pending operations revalidate current authority at final execution and cannot transfer silently to a substitute source. One central lifecycle mechanism serves both types; history, audit, versioning, atomicity, concurrency safety, lockout protection, and no ordinary runtime hard deletion remain mandatory. Apply the current Group 13 record-purpose, retention, preservation and disposal contract; register the applicable verified policy before serving. Do not infer retention from Delegation validity.

### 8.8 Delegation Lifecycle States and Transitions

The authoritative states are Scheduled, Active, Suspended, Expired, Revoked, and Terminated. Approval Pending and Rejected belong to the separate Approval Request lifecycle.

| State | Definition |
|---|---|
| Scheduled | Authorized Delegation whose Start Time has not arrived; no authority is usable |
| Active | Validity has started and Delegation is not explicitly suspended or terminal; authority remains subject to current conditions |
| Suspended | Explicit authorized suspension of the complete Delegation; no authority is usable; original validity continues |
| Expired | End Time reached; terminal |
| Revoked | Permanent authorized cancellation or recipient relinquishment; terminal |
| Terminated | Essential Account or underlying authorized relationship permanently ended; terminal |

Initial state is determined at authorized creation. An authorized Delegation with a future Start Time begins in Scheduled. An authorized Delegation created within its valid interval begins in Active, subject to current eligibility. A pending Approval Request is not an authorized Delegation and therefore has no Delegation lifecycle state. A new Delegation must not be created with an already exhausted validity interval. Initial state selection cannot bypass applicable approval, current authority, recipient eligibility, Delegation eligibility, Scope, limits, duration, or other security requirements.

| Current state | Scheduled | Active | Suspended | Expired | Revoked | Terminated |
|---|---|---|---|---|---|---|
| Scheduled | — | Allowed | Allowed | Allowed | Allowed | Allowed |
| Active | Prohibited | — | Allowed | Allowed | Allowed | Allowed |
| Suspended | Allowed | Allowed | — | Allowed | Allowed | Allowed |
| Expired | Prohibited | Prohibited | Prohibited | — | Prohibited | Prohibited |
| Revoked | Prohibited | Prohibited | Prohibited | Prohibited | — | Prohibited |
| Terminated | Prohibited | Prohibited | Prohibited | Prohibited | Prohibited | — |

All unlisted transitions are prohibited. Each permitted transition has these conditions:

- **Scheduled → Active:** Start Time is reached; the transition is automatic at the validity boundary, not an early manual activation; the Delegation is not explicitly suspended or terminal. Reaching Start Time causes the lifecycle transition to Active even if a temporary authorization condition is missing. The Delegation may therefore be ineffective while Active until current authority, eligibility, Scope, limits, catalogue status, and security conditions permit use; missing temporary conditions must not indefinitely preserve Scheduled status.
- **Scheduled → Suspended:** An authorized issuer or governing authority explicitly suspends the Delegation before Start Time. The transition is manual and no delegated authority becomes usable; original validity continues.
- **Scheduled → Expired:** End Time is reached. The transition is automatic at the validity boundary and does not depend on a background job; the Delegation becomes terminal and unusable.
- **Scheduled → Revoked:** An authorized issuer or governing authority permanently revokes the Delegation, or the recipient relinquishes it through the authorized operation. The transition is manual, records the responsible actor/reason, and becomes terminal and unrestorable.
- **Scheduled → Terminated:** The essential Account or underlying authorized relationship permanently ends. The transition is automatic from that permanent lifecycle event or is recorded by the governing lifecycle authority; the Delegation becomes terminal and unusable.
- **Active → Suspended:** An authorized issuer or governing authority explicitly suspends the Delegation. The transition is manual; delegated authority becomes unusable, but the original validity interval continues and is not extended.
- **Active → Expired:** End Time is reached. The transition is automatic at the validity boundary and does not depend on a background job; the Delegation becomes terminal and unusable.
- **Active → Revoked:** An authorized issuer or governing authority permanently revokes the Delegation, or the recipient relinquishes it through the authorized operation. The transition is manual, records the responsible actor/reason, and becomes terminal and unrestorable.
- **Active → Terminated:** The essential Account or underlying authorized relationship permanently ends. The transition is automatic from that permanent lifecycle event or is recorded by the governing lifecycle authority; the Delegation becomes terminal and unusable.
- **Suspended → Scheduled:** An authorized issuer or governing authority performs Resume before Start Time. The transition is manual; the Delegation remains unusable until Start Time, and the original validity interval is not extended.
- **Suspended → Active:** An authorized issuer or governing authority performs Resume during the valid interval. The transition is manual; the Delegation becomes usable only subject to current authorization conditions, and the original validity interval is not extended.
- **Suspended → Expired:** End Time is reached. The transition is automatic at the validity boundary and does not depend on a background job; the Delegation becomes terminal and unusable.
- **Suspended → Revoked:** An authorized issuer or governing authority permanently revokes the Delegation, or the recipient relinquishes it through the authorized operation. The transition is manual, records the responsible actor/reason, and becomes terminal and unrestorable.
- **Suspended → Terminated:** The essential Account or underlying authorized relationship permanently ends. The transition is automatic from that permanent lifecycle event or is recorded by the governing lifecycle authority; the Delegation becomes terminal and unusable.

Resume never activates early or extends expiry. Passing Start Time does not automatically resume an explicitly suspended Delegation. After End Time no modification or Resume revives the Delegation. The first valid terminal state is final and cannot transition even to another terminal state. Concurrent transitions require atomicity, current-version validation, valid transition checks, and current authority. No unapproved conflicting-event precedence is invented.

Delegated Authority is usable only in Active state subject to current conditions. Authorized modification is permitted in Scheduled, Active, and Suspended states; Suspend in Scheduled and Active; Resume only in Suspended; Revoke and recipient relinquishment in Scheduled, Active, and Suspended; details and history in every state; ordinary runtime hard deletion never. Every operation remains subject to current authority, applicable approval, Permission Emergency Freeze, and independent security controls. Invalid or unauthorized transitions are denied.

### 8.9 Project-wide Lifecycle Documentation Standard

Every authoritative lifecycle definition must include:

1. Complete list of valid states.
2. Exact definition of each state.
3. Initial state or valid initial-state conditions.
4. Allowed operations in each state.
5. Prohibited operations in each state.
6. Complete transition matrix.
7. Preconditions for every transition.
8. Authorized actors or governing authority.
9. Manual versus automatic transition behavior.
10. Effects on authorization and effective authority.
11. Cross-impact on related entities and records.
12. Restoration and Reactivation requirements.
13. Terminal states and their finality.
14. Effects on pending operations.
15. Audit and Historical Integrity requirements.
16. Concurrent and invalid transition handling.

This standard applies immediately to Group 07 Delegation lifecycle documentation and to future lifecycle documentation through existing authoritative routing. It does not create competing authority, reopen accepted lifecycles, or manufacture transitions where an approved product decision is absent. Other lifecycles receive it through separately authorized reconciliation stages.

---

### 8.10 Restriction Governance Boundaries (08.01-A)

Main Portal Platform Governing Authority and SaaS Service Provider Authority are distinct. Main Portal, Sub-Portal, and Organization have independent ordinary internal Direct Deny governance. An Organization is an independent Customer Business, not an ordinary structural child of its SaaS Service Provider. A Provider–Customer relationship does not authorize management of Customer internal Direct Denies or Deny Exceptions. Main Portal and Organization are not ordinary levels of one internal customer Permission hierarchy. Main Portal retains supreme Platform Authority and expressly approved central operations; any special central restriction affecting Customer internal authority requires an expressly approved central governing operation with defined purpose, jurisdiction, and limits. No such authority follows merely from Account Context, Provider status, Provider scope, platform placement, ownership, Mapping, Role name, or Administrative Designation. Organization governs direct structural Distributor and Shop children only through the approved Parent–Child path. Direct Deny remains independent of Platform Security, Account Lifecycle, Permission Emergency Freeze, Module Availability, Subscription Entitlement, User Scope, Sensitive Clearance, and Stable Core.

### 8.11 Direct Deny Identity and Management (08.01-B)

Each Direct Deny is an independent persisted User-specific restriction with stable unique identity referencing an authoritative Permission. A positive grant need not already exist. The Permission must be registered, applicable, and within authorized restriction jurisdiction. The logical identity includes Subject User, exact Account Context, Governing Entity/jurisdiction, Permission, Business Context, Target Boundary, Creator, Authority Provenance, Reason, lifecycle/effective validity, version, and history. A Direct Deny does not modify Role membership, stored direct grants, Operational Delegation, User Scope, Business Scope, Ownership, Administrative Designation, Permission Category, or status.

Independent Denies may differ by Permission, Target Boundary, and governing jurisdiction and may overlap. A surviving deny continues after another is removed. Equivalent nonterminal restrictions under the same Governing Entity, Subject, Permission, and Target Boundary use versioned modification rather than unnecessary duplication; no physical uniqueness constraint is prescribed. Deny governance belongs to the relevant Entity, not personally to the Creator. Creator and provenance remain historical; current Restriction Management Authority is required and differs from operation-use, grant, and Role-management authority. Administrative Delegation may manage restrictions only when the exact capability is eligible and delegated. Unauthorized self-management/upstream changes are prohibited. Central Authorization applies matching unwaived Denies to Role, direct, and Operational grants with audit, version, atomicity, concurrency, and lockout protection.

### 8.12 Direct Deny Target Selectors (08.01-C)

Direct Deny selectors are independent of User Assigned Scope selectors. Supported Entity selectors are Self Entity, Explicit Selected Entities, Current Eligible Entities Snapshot, and separately authorized Dynamic Eligible Entities. Each binds Governing Authority, Subject, Account Context, Permission, and Business Context; selecting an Organization does not select structural children automatically. Snapshots capture eligibility at authorized capture time; new Entities require versioned modification.

Dynamic Deny requires separate authority, fixed anchor, supported Entity kinds, approved relationship predicates, and current/future eligibility. It covers future eligible targets, not future Permission definitions. Arbitrary SQL, scripts, uncontrolled filters, Provider relationships, Ownership, Common Ownership, and Mapping create no Dynamic Deny jurisdiction. Selectors do not modify User or Business Scope. Context and Target Eligibility are evaluated on each decision. Boundary changes are versioned; narrowing is a potential access expansion, widening requires current authority and applicable approval/lockout. Selector modification must not circumvent Deny Exception governance or applicable configured approval requirements. Governing Entity, Subject, Permission, or fixed-anchor changes require a new Deny. Record applicability follows §8.16.

### 8.13 Deny Exception Architecture and Precedence (08.02)

A Deny Exception is an explicitly authorized limited carve-out from exactly one eligible Parent Direct Deny. It has stable identity and cannot change the Parent Subject, Permission, or Governing Context. It creates no Permission, Role, Scope, Clearance, Delegation, or Account authority. Each Exception affects only its Parent; any matching unwaived Deny continues to block. Positive authority and all mandatory conditions remain necessary even when Denies are waived. Exceptions cannot override Scope exclusions, Stable Core, lifecycle, association, invalid Scope, Permission freeze/applicability, Entitlement, Clearance, or other independent restrictions.

Supported Entity Exception selectors are narrower Self Entity, Explicit Selected Entities, and Fixed Snapshot. Dynamic/future Entity Exceptions are not supported. For a Dynamic Direct Deny, distinguish fixed Exception coverage over explicitly selected current eligible targets from the remaining eligible future-target coverage; an Exception does not silently cover future targets. New Entities are not added automatically. Record Exceptions follow §8.16. An Exception must remain narrower than its Parent; a single Exception or multiple Exceptions collectively cannot fully neutralize a Direct Deny to circumvent Deny Removal governance. Evaluate aggregate Exception coverage against the actual approved Parent Deny boundary and effective access impact. Exception management follows legitimate Parent jurisdiction and requires current explicit Exception Management Authority; Creator status or Deny-creation authority is insufficient. Administrative Delegation is permitted only for explicitly eligible bounded Exception Management.

Exceptions may be time-limited or open-ended within the Parent boundary. Parent modification requires Exception cross-impact review; Parent Scope/duration changes do not automatically expand Exceptions. New, widened, extended, or other access-expanding Exceptions require impact evaluation and configured approval where applicable, without a universal approval floor. Central authorization, audit, history, versioning, atomicity, and concurrency remain mandatory.

### 8.14 Direct Deny Lifecycle (08.03)

Only Scheduled, Active, Expired, Revoked, and Terminated are Direct Deny states. Approval Pending/Rejected belong to Approval Requests. Scheduled is an authorized future-start restriction not yet effective. Active is effective interval started and restriction applies within its boundary, subject to valid Exceptions. Expired is End Time reached and terminal. Revoked is authorized permanent removal and terminal. Terminated is permanent loss of essential Subject Account/governing context and terminal. Suspension and Resume are not supported.

Future-start creation begins Scheduled; creation within a valid interval begins Active. Pending approval creates no Deny. Exhausted validity is prohibited. Creation requires current authority, eligibility, security, and configured approval.

| Current state | Scheduled | Active | Expired | Revoked | Terminated |
|---|---|---|---|---|---|
| Scheduled | — | Allowed | Allowed | Allowed | Allowed |
| Active | Prohibited | — | Allowed | Allowed | Allowed |
| Expired | Prohibited | Prohibited | — | Prohibited | Prohibited |
| Revoked | Prohibited | Prohibited | Prohibited | — | Prohibited |
| Terminated | Prohibited | Prohibited | Prohibited | Prohibited | — |

Each permitted transition has these conditions:

- **Scheduled → Active:** Start Time is reached; the governing lifecycle system performs the transition automatically and the restriction becomes effective within its boundary. It is time-driven and does not wait for a background job; temporary authorization conditions do not preserve Scheduled status.
- **Scheduled → Expired:** End Time is reached. The transition is automatic at the approved validity boundary; delayed persistence or audit reconciliation does not change effective validity.
- **Scheduled → Revoked:** An authorized actor with current Restriction Management Authority performs an authorized cancellation; the restriction becomes terminal and ineffective.
- **Scheduled → Terminated:** The governing lifecycle system records permanent loss of an essential Subject Account or governing context; the restriction becomes terminal and ineffective.
- **Active → Expired:** End Time is reached. The transition is automatic at the approved validity boundary and the restriction ceases to apply.
- **Active → Revoked:** An authorized actor with current Restriction Management Authority performs authorized removal; the restriction becomes terminal and ineffective, recording the required audit facts.
- **Active → Terminated:** The governing lifecycle system records permanent loss of an essential Subject Account or governing context; the restriction becomes terminal and ineffective.

Every manual transition validates current state, version, and authority atomically. Time effects do not depend on background jobs. Terminal states are final, cannot transition to another terminal state or restore, and a later restriction has a new identity.

| Operation | Scheduled | Active | Terminal |
|---|---|---|---|
| Effective restriction | No | Yes, subject to applicability and Exceptions | No |
| Authorized modification | Yes | Yes | No |
| Start Time modification | Yes, subject to impact/approval | No | No |
| Set or modify expiry | Yes | Yes | No |
| Authorized revoke | Yes | Yes | No |
| Suspend or Resume | No | No | No |
| Terminal restoration | No | No | No |
| Authorized view/history | Yes | Yes | Yes |
| Ordinary runtime hard delete | No | No | No |

Every Deny has explicit Start Time and may be time-limited or open-ended. No numeric maximum/default is implied. Scheduling or advancing expiry, narrowing targets, or converting open-ended validity to time-limited validity is evaluated as a potential access expansion and requires applicable configured approval. Actual expiry occurs at the approved time without duplicate approval and is audited. An Active Deny cannot return to Scheduled through Start Time modification. Suspension, Resume, and terminal restoration are prohibited. Revocation records Reason, Responsible Actor, Effective Time, and historical provenance; a Subject User cannot independently revoke or relinquish the Subject User's own Deny. A completed Deny remains Entity-governed despite Creator authority loss; current management requires current authority. Subject Account lock, suspension, or deactivation preserves it, and Account restoration does not remove a surviving valid restriction. Permanent Account termination terminates associated nonterminal Denies. Old Denies do not transfer to an independent new Account. Permanent loss of one target in a multi-target Deny does not automatically terminate the Deny against other eligible targets. Temporary grant, Scope, Permission Freeze, or Entity lifecycle changes do not delete an independent valid Deny. Provider migration does not modify Customer-owned Denies. Scheduled/Active modification is versioned and impact-evaluated; Subject, Permission, Governing Entity, or fixed-anchor changes require a new identity. Effective restriction exists only in Active; modification, expiry, and revoke are allowed only in nonterminal states; view/history is allowed in all states; hard delete is prohibited. Related Exceptions and pending operations are revalidated. Concurrent and invalid transitions are rejected atomically using current state, version, and authority.

### 8.15 Deny Exception Lifecycle (08.04)

Only Scheduled, Active, Suspended, Expired, Revoked, and Terminated are Exception states. Approval is separate. Scheduled is future-start; Active is interval started subject to Parent applicability; Suspended is explicit suspension with no carve-out and validity continuing; terminal states are Expired, Revoked, Terminated. Future-start creation begins Scheduled; creation within interval begins Active; pending approval creates no Exception; exhausted validity and terminal Parent creation are prohibited.

| Current state | Scheduled | Active | Suspended | Expired | Revoked | Terminated |
|---|---|---|---|---|---|---|
| Scheduled | — | Allowed | Allowed | Allowed | Allowed | Allowed |
| Active | Prohibited | — | Allowed | Allowed | Allowed | Allowed |
| Suspended | Allowed | Allowed | — | Allowed | Allowed | Allowed |
| Expired | Prohibited | Prohibited | Prohibited | — | Prohibited | Prohibited |
| Revoked | Prohibited | Prohibited | Prohibited | Prohibited | — | Prohibited |
| Terminated | Prohibited | Prohibited | Prohibited | Prohibited | Prohibited | — |

Scheduled → Active is automatic at Start Time when not suspended or terminal; lifecycle activation is independent of temporary effective-authorization conditions and missing temporary conditions do not preserve Scheduled status. Scheduled → Suspended is an authorized manual suspension before Start Time; Scheduled → Expired is the Exception's own End Time; Scheduled → Revoked is authorized cancellation; Scheduled → Terminated is permanent dependency loss. Active → Suspended is authorized manual suspension; Active → Expired is the Exception's own End Time; Active → Revoked is authorized cancellation; Active → Terminated is permanent dependency loss. Suspended → Scheduled requires authorized Resume before Start Time; Suspended → Active requires authorized Resume during the valid interval. Resume requires current authority, remaining validity, target eligibility, applicable restoration conditions, effective-impact evaluation, and configured access-expansion approval. Suspended → Expired follows own End Time; Suspended → Revoked/Terminated follows authorized cancellation/dependency. Explicit Suspension is not automatically reversed at Start Time. Resume does not activate early, extend expiry, or revive terminal state. Active cannot return to Scheduled through Start Time modification. First terminal state is final; invalid/concurrent transitions are denied atomically using current state, version, and authority.

| Cause | Restoration requirement |
|---|---|
| Temporary ordinary Business or Contextual condition | May become effective when all current requirements permit |
| Temporary target Entity suspension | May become effective when all current requirements permit |
| Global Permission Emergency Freeze | Approved reactivation and current requirements; no bypass of independent Restoration Review |
| Subject Account Lock | Explicit Restoration Review |
| Subject Account Suspension | Explicit Restoration Review |
| Subject Account Deactivation | Explicit Restoration Review |
| Subject Scope removed and restored | Explicit Restoration Review for affected coverage |
| Parent Deny target removed and reintroduced | Explicit Restoration Review for affected coverage |
| Explicit Exception Suspension | Authorized Resume |
| Parent Direct Deny terminal | No restoration |
| Exception terminal | No restoration |

Each Exception remains bound to its exact Parent identity. A Parent Direct Deny may be Scheduled or Active at authorized Exception creation, but no independent carve-out exists before the Parent is applicable. Parent terminal state terminates related nonterminal Exceptions; already terminal Exceptions retain their established terminal states. A new Deny inherits no Exception, and an old Exception cannot transfer to an independent new Account or Direct Deny identity. Exceptions have no effect outside Parent boundary/interval. Exception duration is independent of Parent duration changes, while effectiveness cannot exceed Parent validity. Suspension stops the carve-out without changing Parent or extending validity. Durable evidence preserves every required Restoration Review. Returning eligibility does not clear review. Restoration Review is an independent effective-authorization condition, not a lifecycle state, and validates current authority, Parent Deny, target eligibility, remaining validity, narrower-boundary requirements, aggregate Exception coverage, and applicable security controls. Creator authority loss does not automatically remove a completed Entity-governed Exception; current management is still required. Subject termination or essential context loss terminates affected nonterminal Exceptions. Customer Service Provider Migration does not modify Customer-owned Exceptions. Modification is versioned; target/duration expansion requires impact and applicable approval; Parent identity, Subject, Permission, and governing context cannot change in place. Audit records applicable Reason, Responsible Actor or system cause, Effective Time, and historical provenance. No hard delete. Pending operations revalidate authority, Parent, version, target, restoration, and approval.


| Operation | Scheduled | Active | Suspended | Terminal |
|---|---|---|---|---|
| Effective carve-out | No | Yes, subject to current conditions and Parent applicability | No | No |
| Authorized modification | Yes | Yes | Yes | No |
| Suspend | Yes | Yes | No further transition | No |
| Resume | No | No | Yes, subject to current authority/restoration/approval | No |
| Revoke | Yes | Yes | Yes | No |
| Authorized view/history | Yes | Yes | Yes | Yes |
| Terminal restoration | No | No | No | No |
| Ordinary runtime hard delete | No | No | No | No |

### 8.16 Record-level Authorization and Binding (08.05)

Operation Authorization, Mandatory Target Validation, and Selective Independent Record Binding are distinct. A Resource is not an individual record; a row or identifier does not itself require Record Binding. Every applicable record operation validates authoritative target, Account Context, Entity relationship, jurisdiction, operation eligibility, and lifecycle. Record identity grants no authority and Record Binding creates neither Permission nor Scope.

Record Binding Definitions are development-controlled and reference Permission identity, Resource/Action, Record Type, target resolution, Entity/Account Context, participant/relationship, and operation semantics. Runtime administrators cannot toggle required binding. One central Record Target Resolution mechanism is used under Central Authorization.

The classified Resource Families retain their applicable operation boundaries. Independent Record Binding is limited to Distributor–Shop Mapping, [Support Record-binding Family](../Group-15/15-Support-Service-Desk-and-Ticket-Management.md) and [Session Record-binding Family](../Groups-01-14/04-Authentication-and-Security.md#8-decision-0408--central-session-and-token-management-0408-a). Support and Session use authorized exact parent/child record binding for their registered operations; no generic record-specific positive grant or inferred expansion of unrelated families. Mandatory target validation remains universal.

| Operation | Existing Mapping Record required | Independent Record Binding |
|---|---|---|
| Mapping Initiation | No | No |
| Mapping Acceptance | Yes | Yes |
| Mapping Rejection | Yes | Yes |
| Mapping Withdrawal | Yes | Yes |
| Mapping End / Termination | Yes | Yes |
| Mapping History View | Yes | Yes |

Mapping preserves Group 01: initiation has no record ID; Acceptance is Recipient-only for Pending; Rejection is Recipient-only; Withdrawal is Initiator-only; End follows approved lifecycle; History requires authorized participation. Mapping does not merge Account Contexts or create cross-Organization authority. Legacy Verification and Confirmation Code Exchange are not approved. Record-specific Direct Deny supports Specific Record, Explicit Selected Records, and Current Eligible Records Snapshot; no Dynamic/Future Record Selector is introduced. Record Exceptions support the same narrower selectors and no Dynamic/Future Record Exception. No record-specific positive-grant architecture is introduced. An Entity-level Direct Deny covers matching operations against eligible records created subsequently within its approved Entity boundary. A limited Record-specific Exception may waive the applicable portion of an Entity-level Direct Deny within the exact Parent Deny boundary.

All applicable list, search, individual, mutation, bulk, export, count, and aggregate operations use operation-specific authorization; visibility does not imply mutation. Missing, invalid, foreign, ambiguous, unrelated, or unauthorized targets fail closed. Operation-specific filtering must not expose unauthorized record data, history, counts, or aggregation information indirectly. Creation does not require an identifier before a record exists. Pending operations revalidate identity, context, version, authority, and lifecycle. Central enforcement applies across APIs, services, jobs, clients, bulk operations, and alternate paths.

---

## 9. Users, Roles, Permissions, and action authorization

### 9.1 Separate authorization dimensions

The CBMS authorization model must answer three distinct questions:

- **Where may the business-level authority be made available?** — Business Available Authority Scope.
- **Where may this individual User act?** — User Assigned Authority Scope.
- **What may this User do there?** — Role-based or User-specific Permissions.

A Role or Permission must not expand the User's assigned business scope. Business availability must not be treated as an individual User grant.

### 9.2 User-to-business association

A User must have an explicit, valid association with the target business context before business permissions can be applied. A User's access to one business does not automatically grant access to another business, even where the same person owns both businesses.

A User's level or association with an Organization, Distributor, or other business does not automatically grant access to every subordinate or related entity. User Assigned Authority Scope must separately identify the entities or business areas that the User may access.

### 9.3 Explicit scope assignment

The system must support explicit assignment of a User Assigned Authority Scope from the relevant Business Available Authority Scope. The assignment may cover:

- One specific Business Entity or operational unit.
- A selected set of multiple entities.
- The full available scope, only when explicitly and validly assigned.
- A partial scope that intentionally excludes other available entities.
- Explicit exclusions where permitted by the governing assignment model.

The assignment must not exceed the assigner's own authority or the Business Available Authority Scope available to the assigning business. A User, Role, or lower-level administrator cannot assign a scope that they are not authorized to grant. Scope assignments, changes, and revocations must be auditable.

### 9.4 Role-based and User-specific permissions

Permissions must support assignment through Roles and direct User-specific rules. This allows different Users in the same business, or Users with different Roles, to perform different actions within their respective User Assigned Authority Scopes.

Role assignment does not itself grant access to every entity available to the business. A Role's action permissions operate only within the User's valid assigned scope and business context.

### 9.5 Action-oriented permission types

Permissions represent actions, not business areas. Common action types include:

- View/read.
- Create.
- Update/edit.
- Delete.
- Approve.
- Reject.
- Export.
- Configure/override, where explicitly permitted.
- Other distinct operations needed by CBMS modules.

A permission to perform one action does not imply permission to perform another action.

#### 9.5.1 Permission administration and global status

Main Portal controls supported module availability (Section 14.4) and exclusively controls global permission Active/Inactive through explicitly authorized users. It does not determine ordinary local user/role assignments. Each Business Entity owns its permission assignments and roles; Organization retains governing management authority for its structural Distributor and Shop children. Child entities may administer their own permissions only when the Organization explicitly grants that management authority and the acting individual has effective management permission, grant authority and scope. Otherwise an authorized Organization actor performs the operation. No authority follows from a role name, a service-provider relationship, or a mapping alone. Legal Ownership does not independently create authorization. Administrative Designation is distinct from Legal Ownership and does not automatically grant general Roles, Permissions, or Scope. Existing specifically approved administrative jurisdiction remains governed by the applicable Master Decisions sections, including Group 05 §15.12. The term Owner must not be interpreted to infer authority beyond those explicit rules; the protected Main Portal Owner's supreme authority is expressly established by §15.13, not by Legal Ownership. Ordinary delegation cannot exceed the governing authority or cross tenant boundaries.

Assignable is a separate catalogue control: nonassignable prevents new grants while retaining existing effective grants and permitting authorized removal. Local assignment decisions belong to the authorized business; a catalogue-wide assignment restriction cannot be bypassed. Do not create a duplicate local permission catalogue.

Inactive is a global emergency freeze for defects or security incidents. It immediately prohibits operation execution and all new or removed direct/role permission assignments, including role membership assignment or revocation when the role contains an inactive permission. Existing assignments remain stored unchanged. Grant-bearing delegation, bulk or indirect paths, Role modification, Role deactivation, Role reactivation, Role archival, Template copying, Template refresh, and alternate writers must not circumvent applicable freeze restrictions. Independent account suspension and session/token revocation remain available to authorized actors. Reactivation is Main Portal-only; retained grants become effective only if all other authorization conditions hold. Pending operations revalidate current status and authority; no stale approval bypasses the freeze. Catalogue identity and development-defined applicability are immutable at runtime; no entity applicability editor is permitted.

#### 9.5.2 Final Group 06 Resource, Action, Permission, Category, Role, and Template baseline

Group 06 establishes three independently governed logical catalogues: Resource Catalogue, Action Catalogue, and central Permission Catalogue. Each has stable, unique, immutable logical identity under centralized governance and the Single Source of Truth. A Resource is a protected subject, functional capability, or operation domain, not an individual business record; multiple records may relate to one Resource definition. Resources and Actions must reuse equivalent authoritative definitions, reject duplicate, ambiguous, incompatible, or semantically overlapping definitions, and remain development-registered. An Action has clear stable operation semantics; generic CRUD Actions must not replace a distinct operation whose business meaning or authorization requirements differ. An Action definition does not itself authorize execution.

Every Permission explicitly binds its authoritative Resource, Action, and executable operation semantics. Only explicitly registered Resource–Action combinations are valid; the system must not generate every possible combination automatically. Resource or Action existence does not create a Permission or grant authority. Every Permission retains stable identity and explicit Entity applicability with referential, semantic, and historical integrity. Resource, Action, and Permission registration and semantic changes are development-controlled. Runtime editors cannot create or alter Resource definitions, Action definitions, Permission identities, or Permission applicability. Main Portal governance remains responsible for Friendly Labels, global Active status, and Assignability. A label change does not change identity or existing grants. Independent logical catalogues do not prescribe separate tables, services, evaluators, or other physical design; physical representation, technical identifiers, constraints, migrations, and concurrency mechanisms remain implementation decisions.

Group 06 establishes an independent central Permission Category Catalogue containing exactly Normal and Sensitive. Every Permission has exactly one valid Category association; Unclassified is not a third Category, and a missing or invalid Category cannot permit registration or execution. Categories have stable independent logical identities. Category classification is globally governed and development-controlled; runtime administrators cannot classify or reclassify Permissions. Reclassification is an authorized development change and requires preservation of Permission identity, Resource/Action bindings, stored grants, history, and audit. Authorized reclassification requires integrated cross-impact review and appropriate revalidation of affected Roles, Users, grants, Templates, pending operations, and enforcement points. Actual Permission execution uses the current effective Category and applicable security controls. Existing stored grants and pending operations must not bypass newly applicable controls merely because they originated under a previous classification. A Permission retains one Category across every applicable Entity Type, while Category and Entity applicability remain independent. An additional Category requires explicit Project Owner approval. Reclassification does not create a universal approval, MFA, or clearance requirement.

Permission Category is distinct from Resource classification, Data/Field Classification, Sensitive Role/User Clearance, Permission Grant, Authority Scope, and Approval Policy. Normal Category does not authorize Sensitive Data disclosure. Sensitive Category does not grant Permission, Role, Scope, Clearance, or administrative authority and does not create a universal MFA or approval floor. Existing operation-specific security and clearance requirements remain applicable; detailed Field Classification and Sensitive Clearance governance is authoritative in §§11.16–11.23.

Group 06 supports three logical Template types through one central Template Management Mechanism: Main Portal-owned Global Default Templates, Entity-owned Local Override Templates derived from a Global Template, and independent Entity-owned Local Templates. Each Template has stable identity, exact ownership, metadata, version, eligible Permission selections, provenance, history, and audit. Global Templates are available only to eligible Entity Types and remain within authorized Main Portal jurisdiction. Eligible Entities may create and manage Local Templates and Overrides under Permission, Scope, applicability, and configured approval. Service Provider relationships create no Customer Template authority; no Entity receives another Entity's Local Templates automatically; Main Portal status alone is not unrestricted Local Template authority.

A Local Override records its source Template ID and Version, does not modify the Global Template, does not establish live inheritance, and does not automatically receive later Global changes. Multiple Local Variants may derive from one Global Template. An Entity may choose one preferred Local Override or the Global Default for each corresponding Global Template; the choice affects only future explicit Role creation. Changing the preference never changes existing Roles, Role Permissions, User assignments, or effective authority. If the selected Local Template is archived or unavailable, no silent substitution occurs; an eligible explicit selection is required. Default selection creates neither Roles nor User assignments.

A Template may contain a suggested Role name, description, eligible Permission selections, and Template metadata. It is not a Global Role Master or independently maintained blueprint catalogue. Approved creation methods are: independent Role; Role from eligible Template; independent Template; Template from eligible Permission selections of an existing Role; and explicitly authorized atomic combined Role-and-Template creation. A Template does not require an existing Role, may produce multiple independently identified Entity-owned Roles, and is never directly assignable to a User. Actual Roles retain independent identity, ownership, Permission membership, lifecycle, version, and assignments.

Global Templates are starting points, not Permission ceilings. Local Overrides may add or remove eligible selections, but every operation must validate current applicability, Active and Assignable status for new grants, Grant Authority, exact Entity ownership/context, applicable approval, and current security controls. Template authority does not grant Role-assignment or Permission-grant authority. Templates cannot change Permission Categories or copy Users, assignments, Scope, Delegation, Direct Deny, Deny Exceptions, Sensitive Clearance, Approval Policies, Legal Ownership, Administrative Designation, Subscription Entitlements, or other independent authority.

Derived Templates and Template-based Roles record source Template ID and Version. Global changes do not automatically change Local Overrides or Roles; Local changes do not automatically change Roles; refresh does not automatically change assignments. Local Override refresh requires explicit authorization and Three-way Difference Review of the original Global Version, current Local Override, and latest eligible Global Version. The review preserves deliberate valid customizations, identifies additions/removals/conflicts/eligibility changes, does not silently restore removed Permissions or expand authority, and requires explicit resolution of material changes. Actual Role refresh is separate and must review versions, customizations, Permission changes, applicability/status, Grant Authority, affected assignments, and configured expansion approval. Template refresh cannot bypass assigned-Role modification controls.

Archived Templates cannot be sources for new Roles, new Templates, or refresh. Archiving a Global Template does not archive Local Overrides; eligible Local Templates retain independent lifecycle and may continue under current catalogue and authorization controls. Existing Roles and assignments are unchanged by Template archival. Template archival is not a Permission emergency freeze. Template identity, provenance, version history, ownership isolation, atomicity, concurrency safety, and audit remain preserved. No additional Template restoration model or physical schema is prescribed here.

Every Role has stable unique immutable identity, exactly one owning Business Entity, name, description, version, lifecycle state, and source Template provenance where applicable. The same name may exist independently in different Entities; Active and Inactive names are unique within one owner. Archived names may be reused by a new Role, but identity and historical assignments are never reused. Name changes do not change identity or assignments. Authorized modification is permitted for assigned and unassigned Roles; assignment revocation is not a prerequisite. Changes are classified as metadata-only, expansion, restriction, mixed, or Template-based with actual effects. Mixed changes cannot bypass expansion controls. New selections require current applicability, Active status, Assignability, Grant Authority, and security validation; configured approval applies where required. Before applicable approval or execution, perform impact review of the proposed change and all affected assignments and identify possible authority changes. Preserve existing valid assignments and require atomic, concurrency-safe execution; this does not create a universal approval floor.

While a Role change is pending approval, the prior effective definition remains authoritative, subject to current Permission freezes, account restrictions, revocations, and independent controls. Final execution revalidates Role version, actor authority, Permission/security requirements, affected assignments, impact, atomicity, and concurrency. Stale proposals cannot overwrite concurrent changes. Historical Role versions and audit remain preserved. Restoring an earlier version is a new authorized change, not an unrestricted rollback.

The only Role states are Active, Inactive, and Archived. Active Roles may be modified and assigned under authorization and contribute applicable Permissions through valid assignments. Inactive Roles contribute no effective Permissions, cannot receive assignments, retain stored assignments, may receive definition changes for future reactivation, and may be reactivated only after current Permissions, assignments, Account States, Account Contexts, Scope, and security requirements are reviewed. Reactivation does not silently restore ineligible authority. Archived Roles are final and irreversible, end current User–Role assignments while preserving history, cannot receive assignments, cannot return to Active or Inactive, cannot become assignable, and must not be hard-deleted in normal administration; replacement requires a new identity.

Role lifecycle remains independent of Permission, Template, User Account, and Business Entity lifecycles. Role changes do not automatically change other Roles or Direct Grants. Central Authorization evaluates all applicable grant sources and restrictions. Administrative Lockout Protection applies to Role modification, deactivation, reactivation, and archival. Role modification, deactivation, reactivation, archival, Template copying, Template refresh, bulk writers, delegation, jobs, clients, and alternate paths cannot bypass the global Permission emergency freeze or permit prohibited grant mutations. Independent authorized Account Suspension and Session/Token Revocation remain available. Role management cannot bypass Direct Deny, Scope, Clearance, Entitlement, Approval, Account Context isolation, or other approved boundaries. Module Availability and Subscription Entitlement remain independent Group 11 controls.

### 9.6 Example: different User scopes within one Organization

Assume Organization A's Business Available Authority Scope may include Distributor D1 and Shops S1, S2, and S3 where permitted by the applicable authority rules.

- User U1 is associated with Organization A and is assigned only Organization A and Shop S1. U1 cannot access D1, S2, or S3 merely because U1 is an Organization-level User.
- User U2 is associated with Organization A and is assigned Distributor D1 and Shop S2. U2 cannot access S1 or S3 unless those entities are also assigned.
- User U3 is explicitly assigned the full available scope and may access D1, S1, S2, and S3, subject to Permissions and all other controls.
- Shops mapped to D1 do not enter Organization A's scope merely because of the Mapping; Ownership or Common Ownership never determines scope, and any assignment requires an independent authorized scope rule.

The same Role may therefore operate over different entity sets for different Users. The assigned scope and action Permissions must both be satisfied.

### 9.7 Scope assignment governance

The authority to create, modify, or revoke a User Assigned Authority Scope is itself subject to explicit Permission and Delegated Authority. An assigning User may grant only scope that is available to the assigning business and within the assigner's own authority. Scope assignment must not permit privilege escalation, upward authority, cross-business data access, or bypass of Main Portal governance.

Scope assignments and their effective changes must be auditable. Revoking or narrowing a scope must prevent subsequent access outside the remaining assignment, subject to the platform's applicable security and audit requirements.

## 10. Configuration governance: defaults, inheritance, and overrides

### 10.1 Governing principle

Configuration is hierarchical and must remain subordinate to Main Portal governance and Stable Core boundaries. Each business may maintain independent effective configuration within the authority and override permissions granted to it.

### 10.2 System-defined non-overridable bounds

Where a configuration has system-defined minimum and maximum limits or another immutable allowed-value boundary, those limits are non-overridable. No business-level configuration or delegated permission may bypass them.

These limits protect the system's integrity and remain above all subordinate configuration choices.

### 10.3 Default values

A higher-level portal/business may establish a default value within the system-defined bounds. That default applies downward to subordinate businesses that do not have a valid permitted override.

### 10.4 Inheritance

A subordinate business inherits the applicable effective configuration from its governing higher level unless a valid override applies within that subordinate business's own scope.

The inheritance model is top-down. A lower level cannot force a configuration value upward onto a higher level.

### 10.5 Business-specific override permission

A business may change an inherited/default value only when it has explicit permission to override that specific configuration. Override permission may be granted to one business and withheld from another business at the same or a different level.

### 10.6 Override constraints

- An override must remain within all system-defined minimum/maximum and allowed-value boundaries.
- Override authority must be explicit and independently enforceable.
- An override applies only within the business context for which it is authorized; it must not silently change a sibling business's configuration.
- A business without override permission must use the applicable inherited value.
- Configuration changes and their authorizing permissions must be auditable.

### 10.7 Example

Assume a setting has a system-defined range of 1 through 100 and Main Portal sets the default to 50. A Sub-Portal or Organization may use 50 by inheritance. If a particular Organization receives explicit override permission, it may set its own value to 70. Another Organization without that permission continues to use its inherited value. No override may set the value below 1 or above 100.

### 10.8 Authentication and credential policy governance

The same centralized governance applies to approved authentication, password, OTP, MFA, client, session, and credential-setup settings. Main Portal establishes defaults and non-overridable Stable Core security bounds. Override eligibility is independently controlled per Business Entity and setting; it is not automatically inherited and does not substitute for User Permission or Authority Scope. Main Portal may grant independent override eligibility to an eligible descendant even when its parent lacks override eligibility. When a permitted local override is absent or removed, the applicable inherited policy applies. A permitted local override applies only to its exact context. Where several valid policies apply to one account, the stricter compatible requirements apply. Impossible configurations and configurations that unintentionally eliminate valid authentication access must be rejected. Policy changes resolve trusted server-side context, preserve history and audit, and cannot weaken Central OTP controls, including its fixed Decision 04.01 validity/resend/attempt/blocking boundary, Main Portal-locked security requirements, or other Stable Core security rules.


Domain and White Label configuration follows this Section and the [Domain and White Label supplement, §9](CBMS-Domain-and-White-Label-Governance.md#9-main-portal-operational-settings-inventory). Central operating values, immutable security bounds, supported applicability, entity-owned mappings and authorized presentation settings are distinct; no local override confers hostname eligibility, weakens verification, or transfers ownership/control.

---

## 11. Approval Workflow governance

### 11.1 Approval is a separate control

For an action, the system must be able to determine whether approval is required, the required approval pattern, and the eligible approver(s). Approval requirements are configurable separately from the underlying action Permission.

A User who lacks permission to initiate an action does not gain that permission merely because an approver could approve it. Where an action requires approval, the action is not finalized until the required approval condition is satisfied.

### 11.2 Approval requirement conditions

Approval configuration must support rules that vary by:

- Business.
- Action/operation.
- Role.
- Individual User.
- Eligible approver User(s) or Role(s).

The same action may require approval for one Role but not another. It may require approval for one specific User but not another. Each business must be able to configure its own approval requirements within the authority and governance rules applicable to it.

### 11.3 Approval patterns

The approval model must support, in combination as configured:

1. **Single approval** — one authorized approval is required.
2. **Multiple approvals** — more than one authorized approval is required.
3. **Sequential approval** — approvals occur in a defined order, with a later stage dependent on the earlier stage as configured.
4. **Parallel approval** — multiple approvers may act at the same time.

The model must be configurable to express the required approver count and approval combination for the business action.

### 11.4 Fine-grained combinations

Approval rules must support highly granular combinations so that different Users and Roles can have different approval requirements for the same action. Approval settings must be independently configurable for each business. Every Business Entity may configure approval requirement (including none), eligible users or roles, quorum, stages, user/role defaults and exceptions within its authorized jurisdiction. Organization governs its structural children; local management requires explicit authority as in Section 9.5.1. Higher-level defaults may be inherited when applicable but no software-imposed mandatory approval floor or compulsory security approval may prevent an authorized configuration choice. Removing or reducing significant approval protection requires a clear risk warning and explicit confirmation, with an audit record. This does not remove authentication, authorization, data isolation, lifecycle validation or audit requirements. If approval is configured, enforce exact frozen request, current independent eligible reviewers, distinct quorum, no self/beneficiary approval, expiry and transactional/idempotent execution. See D3 for workflow invariants.

### 11.5 Approval and audit

Approval requests, approver identity, decision, decision time, approval stage, and final outcome must be recorded in the comprehensive Audit Trail. A separate Approval History may be introduced only if a distinct business need is explicitly approved; it must remain separate from the Audit Trail.

### 11.6 Final Approval Architecture and Customer Autonomy (09.01)

Approval is an independent, optional, configurable and customizable business-control capability separate from the underlying Permission. Approval cannot create missing Permission, Scope, Clearance, Delegation, or other authority. No software-imposed universal mandatory approval floor or automatic fallback reviewer is permitted. Disabling approval does not disable independent security, authorization, integrity, lifecycle, Stable Core, Clearance, Entitlement, Direct Deny, Deny Exception, or Account controls. When no approval is required, execute the authorized operation without creating an unnecessary Approval Request.

Every Organization independently determines approval requirements for eligible internal operations and its Distributor/Shop structural network within explicitly authorized jurisdiction. A Service Provider relationship does not authorize creation, modification, imposition, review, or execution of Customer internal approval requirements. Provider policies do not automatically apply to Customers, and Provider migration does not modify Customer-owned approval policies. Main Portal supreme Platform Governing Authority and independent internal approval configuration remain distinct from SaaS Service Provider Authority. Local policy management and overrides require current explicit authority. User, Role, Business, and eligible Target-specific configuration may require, reduce, increase, or remove approval, but operation-use authority does not confer policy-management authority. Requester self-approval and beneficiary own-access-expansion approval remain prohibited.

The platform uses one reusable Central Approval Architecture for current and future approved eligible operations. Integration Definitions are development-controlled; runtime configuration cannot create arbitrary executable operations or uncontrolled business logic. Central Approval remains independent of Domain Validation and execution.

### 11.7 Approval Policy Identity, Sources and Applicability (09.02)

Every Approval Policy has stable unique identity independent of Permission and Role definitions. Its logical context includes Governing Entity, Account Context, Business Context, Policy Source, applicable Subject/Source Reference, Operation, Target Boundary, configuration, version, lifecycle status, Original Creator/provenance, and historical audit. Existing authoritative Operation and Permission references remain the SSOT; no duplicate Permission Catalogue is created. Creator is historical provenance, not permanent management authority. A completed Entity-governed Policy survives Creator Account, Role, or authority loss.

Approved Policy Sources are Business-level, Role-specific, User-specific, and Authorized Inherited Policy. Operation-specific configuration applies independently to each eligible source and is not a competing source family. Role policies reference stable Role identity; User policies reference exact User and Account Context. Independent Accounts do not share policies automatically. Policy selection grants no Permission, Scope, or management authority.

Inherited policies require authorized governing relationship and explicit applicability. Organization may define eligible structural-child defaults within approved jurisdiction, but its internal policies do not automatically cascade to every child. Main Portal and Provider internal policies do not automatically apply to Customer operations. Provider-suggested configuration is voluntary; adoption creates independent Customer policy and later Provider changes do not propagate. No separate Approval Template subsystem is approved for the Foundation.

Target applicability supports eligible Entity, Role, User, Operation, and Target-specific boundaries within legitimate jurisdiction. Policy applicability and User Assigned Scope are independent. Not Configured is absence of applicable configuration, not a lifecycle state; Explicit No Approval Required and Approval Required are meaningful configured outcomes. Invalid or ambiguous configuration fails closed.

### 11.8 Policy Precedence, Composition, Defaults and Overrides (09.03)

Within exact authorized Operation, Business, Account Context, Target, and Governing Jurisdiction, resolution order is: (1) applicable authorized User-specific Policy; (2) composed applicable Role Policies; (3) Local Business Default; (4) Authorized Inherited Default. Explicit No Approval Required is not absence. If no applicable authorized configuration exists, no workflow is required. Invalid or ambiguous configuration is denied, never converted to No Approval.

User-specific configuration takes precedence over Role, Business, and Inherited defaults and may increase/decrease requirements, including an explicit exemption, only with authorized management authority. All applicable eligible Role Policies compose; every independent requirement must pass. A Role No Approval rule cannot cancel another applicable Role requirement. If all applicable Role Policies explicitly require no approval, the composed Role result is No Approval. Do not merge reviewer pools or reduce thresholds. If no Role policy exists, continue to the Business then Inherited source.

Apply source precedence before Target Specificity. Within the same source and subject, a valid more-specific Target Policy may override a broader policy. A lower-precedence source cannot override a higher-precedence source merely by being more specific. Equivalent unnecessary duplicates and unresolved conflicting same-source overlaps are rejected; creation time, IDs, approval counts, or unauthorized priority cannot resolve ambiguity. Safe unresolved cases fail closed. Local, inherited, structural-child, and voluntary-adoption overrides remain within explicit jurisdiction and do not create mandatory floors.

Effective results identify governing sources and versions. Relevant changes revalidate frozen requirements; policy changes never approve old requests; unrelated changes do not unnecessarily invalidate valid requests; completed operations are not retroactively subjected to later policies. Resolution is centralized, deterministic, isolated, audited, versioned, and concurrency-safe.

### 11.9 Approval Configuration and Future Operation Integration (09.04)

Authorized configuration may select eligible operations, Business/Target applicability, Policy Sources, Approval Required or No Approval, Users/Roles, counts, stages/order, supported validity, reasons, and conditional rules. Security sensitivity alone does not impose approval. Independent security and authorization remain mandatory.

Conditional parameters are development-defined with stable identity, semantics, type, operators, and applicability. Customers may configure supported values, comparisons, AND/OR combinations, and outcomes. Runtime administrators cannot introduce SQL, scripts, executable functions, or uncontrolled logic. Rules are deterministic; conflicting outcomes fail closed. Missing, invalid, or ambiguous required parameters fail closed and never silently become No Approval. Values resolve server-side from actual operation context and are revalidated before execution; client claims are not authoritative.

Every eligible Approval-capable Operation requires a development-controlled Common Operation Integration Contract containing stable Operation identity, Permission reference, Entity/Account Contexts, target resolution, conditional parameter definitions/resolution, request validation, Reviewer Authority Binding, final authorization/domain validation, execution, idempotency, audit, version, and cross-impact. Central Approval owns policy resolution, conditions, reviewers, stages, request lifecycle, and coordination; Domain Operations retain validation and mutation. Registering an operation grants no Permission and imposes no approval automatically.

The Approval System is a reusable platform-wide Foundation capability and must not be designed exclusively for currently implemented operations. Every future business module must integrate eligible approval-configurable operations through the Common Operation Integration Contract. Future modules may not introduce competing Policy Resolvers, Reviewer Engines, or Request Lifecycles. Customers independently configure approval, conditions, reviewers, counts, stages, and supported parameters; integration is mandatory for eligible operations, while enabling approval remains the Customer's choice. This does not authorize developing a future module in the current Foundation scope.

### 11.10 Reviewer Eligibility and Authority (09.05)

Policy Management Authority, Reviewer Eligibility, Request-specific Review Authority, and Operation Execution Authority are independent. Selecting a reviewer grants no Permission, Scope, Delegation, or jurisdiction; Review Permission alone does not authorize every request. Every eligible operation requires a development-controlled Reviewer Authority Binding. Selection supports explicit Users, Roles, and combinations, with stable Role identity, individual resolution, and per-stage deduplication. Current eligibility requires Account/Context, operation-specific Review Permission, Business/jurisdiction, association, Scope, target validation, no applicable unwaived restriction, Permission status, Stable Core, Clearance, Entitlement, and requester/beneficiary independence. Provider status, Main Portal Account Context alone, Ownership, Mapping, Role name, and Administrative Designation do not create Customer reviewer authority. Delegated review requires explicitly approved eligible Review Capability; automatic delegation/redelegation is prohibited.

Requester and beneficiary independence applies to every affected beneficiary. Eligible individual candidates and stage requirements are frozen at creation, but authority is revalidated at every decision and final execution. If a reviewer whose approval has already been recorded loses the required eligibility for that decision, preserve the historical decision and invalidate the affected Request; do not continue merely because other reviewers could satisfy numerical quorum. If a frozen reviewer candidate has not voted and loses eligibility, exclude that candidate, preserve the original frozen requirements and bindings, and continue only if all remaining requirements remain valid and required quorums remain achievable; otherwise invalidate the Request. Do not automatically restore an excluded candidate after authority is regained. New Role members do not enter an existing request. Historical decisions remain preserved after authority loss; reviewers are not silently substituted, thresholds lowered, or requests approved for unavailability.

### 11.11 Approval Models and Decision Semantics (09.06)

One reusable stage mechanism supports Single, Multiple, Parallel, Sequential, One-of-two, All eligible reviewers, and valid configured counts. Each stage has stable identity, reviewer pool, and feasible positive required count. Approval Required has at least one stage; No Approval has none. Successor sequential stages cannot accept premature decisions. Independent policies retain separate stages, pools, thresholds, and completion requirements; all pass without arbitrary pool merging.

A User records one decision per stage; multiple Role memberships do not multiply votes. Configured same/distinct-reviewer rules must remain feasible; votes are not reused across stages or policies. Approve/Reject requires current eligibility. Rejection ends the entire pending request, including one-of-two. No response is neither decision. Decisions are immutable history, completed stages accept no additional decisions, and quorum/rejection are atomic. No automatic approval, fallback, threshold reduction, or authority creation is permitted.

### 11.12 Approval Policy Lifecycle (09.07)

Exactly three Policy states exist: **Active** (authorized and eligible for resolution, including No Approval), **Inactive** (retained nonterminal policy excluded from resolution and reactivatable), and **Archived** (permanently retired terminal policy retained for history). Creation may begin Active or Inactive. Pending policy-change requests create no policy; request statuses are not Policy states.

| Current / Next | Active | Inactive | Archived |
|---|---|---|---|
| Active | — | Allowed | Allowed |
| Inactive | Allowed | — | Allowed |
| Archived | Prohibited | Prohibited | — |

Exactly four non-self transitions are permitted: Active → Inactive by authorized deactivation; Active → Archived by authorized retirement or permanent essential identity/context loss; Inactive → Active by current authority, applicability, configuration, and feasibility validation; Inactive → Archived by authorized retirement or permanent essential identity/context loss. Archived is terminal and cannot restore.

| Operation | Active | Inactive | Archived |
|---|---|---|---|
| Policy Resolution | Yes | No | No |
| Authorized versioned modification | Yes | Yes | No |
| Activate | No transition | Yes | No |
| Deactivate | Yes | No transition | No |
| Archive | Yes | Yes | No transition |
| Authorized view/history | Yes | Yes | Yes |
| Controlled copy to new policy | Yes | Yes | Yes, subject to eligibility |
| Ordinary runtime hard delete | No | No | No |

Creation, modification, activation, deactivation, retirement, and reviewer changes require current Policy Management Authority and the currently effective policy governing that operation. A proposed policy cannot authorize its own change. Relevant changes revalidate pending requests. Stable identity/context changes require a new policy; impact, risk confirmation, audit, lockout protection, atomicity, concurrency, provenance, and terminal finality remain mandatory. Creator loss does not remove a valid Entity-governed policy; permanent essential identity/context loss archives it. Provider migration does not alter Customer policies. Policy changes do not approve requests or alter completed operations.

### 11.13 Approval Request Lifecycle (09.08)

Exactly eight Request states exist: **Pending**, **Approved**, **Completed**, **Rejected**, **Withdrawn**, **Expired**, **Invalidated**, and **Execution Failed**. Pending and Approved are nonterminal; the other six are terminal. Approved means approvals are complete, not successful execution. No Approval operations do not require Requests. Approval-required requests begin Pending after current authority, target, payload, policy, and feasible quorum are established.

| Current / Next | Pending | Approved | Completed | Rejected | Withdrawn | Expired | Invalidated | Execution Failed |
|---|---|---|---|---|---|---|---|---|
| Pending | — | Allowed | Prohibited | Allowed | Allowed | Allowed | Allowed | Prohibited |
| Approved | Prohibited | — | Allowed | Prohibited | Allowed | Allowed | Allowed | Allowed |
| Completed | Prohibited | Prohibited | — | Prohibited | Prohibited | Prohibited | Prohibited | Prohibited |
| Rejected | Prohibited | Prohibited | Prohibited | — | Prohibited | Prohibited | Prohibited | Prohibited |
| Withdrawn | Prohibited | Prohibited | Prohibited | Prohibited | — | Prohibited | Prohibited | Prohibited |
| Expired | Prohibited | Prohibited | Prohibited | Prohibited | Prohibited | — | Prohibited | Prohibited |
| Invalidated | Prohibited | Prohibited | Prohibited | Prohibited | Prohibited | Prohibited | — | Prohibited |
| Execution Failed | Prohibited | Prohibited | Prohibited | Prohibited | Prohibited | Prohibited | Prohibited | — |

Exactly ten non-self transitions are permitted: Pending → Approved after all valid decisions; Pending → Rejected by current eligible rejection; Pending → Withdrawn by authorized pre-execution withdrawal; Pending → Expired at validity End Time; Pending → Invalidated when authority, context, target, payload, binding, policy, or feasible quorum fails; Approved → Completed after final validation and successful execution; Approved → Withdrawn before mutation; Approved → Expired before completion; Approved → Invalidated when current frozen requirements fail; Approved → Execution Failed after definitive permanent failure or approved retry exhaustion after authoritative evidence establishes that no successful Business Mutation occurred. Terminal states are final and a new submission has a new Request identity.

Frozen evidence includes request/context, Operation, target, payload, affected subjects, Policy identities/versions, parameters, candidates, stages, validity, Integration Contract, idempotency, and execution evidence. Frozen data cannot be changed arbitrarily and does not freeze live authority. Authority, Scope, target, security, policy, payload, integration, binding, or reviewer loss invalidates affected requests; recorded votes remain history, but stale authorization cannot silently revive. New candidates do not enter existing requests.

Before execution, revalidate requester, reviewers, context, target, payload, policy/parameters, Integration Contract, Direct Deny/Exception/Scope/security, and domain rules. Approval creates no Permission or execution authority. Execute only through the authoritative operation context; mutation and Completed outcome are atomic. Temporary retryable failure may leave Approved, but retry requires the exact request, current authority, policy, decisions, validity, and idempotency. Definitive failure becomes Execution Failed only after absence of successful mutation is established. Uncertain outcomes are not claimed, blindly retried, duplicated, or assigned a new state; approved reconciliation establishes outcome.

| Operation | Pending | Approved | Terminal |
|---|---|---|---|
| Reviewer decision | Yes, current stage | No | No |
| Modify frozen payload | No | No | No |
| Pre-execution withdrawal | Yes | Yes, before mutation | No |
| Final execution | No | Yes, after revalidation | No |
| Safe retry | No | Yes, approved conditions only | No |
| View/history | Yes | Yes | Yes |
| Request restoration | No | No | No |
| Ordinary runtime hard delete | No | No | No |

Emergency restriction remains immediate, reasoned, audited, and separately authorized. Configured Post-event Review references the committed restriction, records outcome, and never re-executes or reverses it automatically. Workflow remains separate from the Comprehensive Audit Trail; no separate Approval History is approved. Atomic concurrency and terminal finality apply.

### 11.13-A Authoritative Execution Outcome Reconciliation (09.08-A)

Approval Request Lifecycle remains exactly the eight states and ten permitted transitions in §11.13. An uncertain Execution Outcome is an independent execution-control condition, not a ninth Lifecycle State. Do not declare an unsupported terminal outcome until the actual Business Outcome is established through authoritative evidence. While outcome remains uncertain, prohibit new execution, blind retry, and duplicate execution. Reconciliation does not extend Request Validity or authorization. Expiry, required authority loss, and other valid invalidation conditions immediately prevent further execution independently of reconciliation. Authorized withdrawal immediately prevents further execution while reconciliation of the attempted operation continues.

During reconciliation, permit only authorized outcome verification and necessary audit operations, not a new business mutation. If authoritative evidence establishes valid Business Mutation within all applicable validity and authorization boundaries, finalize the Request as Completed; delayed successful evidence does not retroactively make a committed operation Expired or Invalidated. If authoritative evidence establishes that no successful Business Mutation occurred, determine the terminal outcome using the applicable valid Expiry, Invalidation, Withdrawal, or Definitive Execution Failure event. Where multiple events exist, use authoritative effective order and the first valid applicable terminal event; never guessed order or arbitrary precedence.

| Authoritative outcome | Applicable event | Required result |
|---|---|---|
| Still uncertain | None | Approved with execution blocked; continue reconciliation |
| Still uncertain | Expiry | Execution blocked immediately; reconcile before terminal classification |
| Still uncertain | Invalidation or authority loss | Execution blocked immediately; reconcile before terminal classification |
| Still uncertain | Authorized withdrawal | Execution blocked immediately; reconcile before terminal classification |
| Valid mutation committed within boundaries | Later expiry, invalidation, or withdrawal | Completed |
| Authoritative evidence establishes that no successful Business Mutation occurred | Applicable expiry | Expired |
| Authoritative evidence establishes that no successful Business Mutation occurred | Applicable invalidation | Invalidated |
| Authoritative evidence establishes that no successful Business Mutation occurred | Applicable authorized withdrawal | Withdrawn |
| Authoritative evidence establishes that no successful Business Mutation occurred | Definitive failure or approved retry exhaustion | Execution Failed, subject to authoritative event order |
| Authoritative evidence establishes that no successful Business Mutation occurred | No terminal event and safe retry conditions | Approved; controlled retry permitted |
| Unauthorized mutation established | Any | Independent Integrity Incident; block further execution and authorized reconciliation |

Safe retry is permitted only when no applicable terminal event exists and the original Request remains fully valid. Retry remains bound to the original Request, Frozen Payload, Operation Identity, and Idempotency Contract. A successful mutation is never executed again, and a new Request identity cannot circumvent duplicate-execution protection. Every eligible Integration Contract must establish authoritative Execution Outcomes and enforce execution cutoff at the authoritative mutation boundary. An operation without cutoff protection and safe reconciliation cannot be enabled for approval-controlled execution.

An unauthorized Business Mutation is recorded as an independent Integrity Incident; it is not concealed by false Completed, Expired, or Execution Failed status. During an unresolved Incident, block further execution and require authorized incident reconciliation without inventing a Lifecycle State or automatic rollback. Preserve audit evidence of attempts, effective lifecycle events, outcome evidence, responsible actors/system causes, and relevant versions. Emergency Post-event Review remains distinct from the committed emergency restriction and never re-executes or automatically reverses it. These rules apply to current and future eligible Operations through the Common Operation Integration Contract. Physical transaction design, concurrency primitives, external protocols, queues, and reconciliation implementation remain deferred technical design.



### 11.14 Permission Writers and Operation Bindings (09.09)

Every path changing stored or effective authority requires authoritative Operation identity, explicit approval applicability, jurisdiction, current authorization, target validation, operation-specific Policy and Reviewer bindings, authoritative parameters, final validation, idempotency/atomicity, and audit. Generic management authority is not proof of operation-specific approval coverage; missing integration is not explicit No Approval. This applies to Role/Template, grants, Parent–Child, Scope, Delegation, Direct Deny/Exception, Catalogue, Policy/reviewer, Account lifecycle/designation/recovery, Mapping, bulk, indirect, API, job, service, controller, and command writers. All alternate paths share the authoritative contracts. Bulk operations validate every affected subject/target and impact; they cannot bypass approval, redelegation, Direct Deny, Exceptions, Scope, Freeze, Account Security, or Lockout Protection. Distributor–Shop internal Approval remains separate from required Recipient Acceptance and policies/Account Contexts are not merged. Complete operation-specific writer and reviewer coverage remains mandatory; registration or an operation row alone does not establish runtime completeness.

### 11.15 Integrated Approval Architecture and Acceptance (09.10)

The logical architecture is: development-controlled Operation Definition; independent Central Authorization; Policy Source Resolution/Precedence; Conditional Evaluation; No Approval or Approval Required path; frozen request/reviewer decisions; final current authorization/domain validation; authoritative execution; durable result/audit. One central resolver, reusable reviewer/stage mechanism, and Request Lifecycle are used; Domain Validation is not a competing Approval Engine. Both Approval and No Approval paths require verification. Conceptual approval, documentary verification, implementation completion, and runtime acceptance remain separate milestones.


### 11.16 Data and Field Classification Architecture (10.01)

Permission Category and Data Classification are independent. The Data Classification Catalogue contains exactly Normal and Sensitive, with stable independent logical identities; any additional category requires separate Project Owner approval. Unclassified is not a third category and means no valid authoritative definition. Every eligible Data Element requires an explicit authoritative definition. Classification grants no Permission, Scope, Delegation, Clearance or management authority.

Field classification is primary. Resource and Record boundaries may provide broader protection; a narrower Field Definition cannot weaken a broader boundary. Nested and related Resources require their own definitions. Normal Clearance covers Normal Data; Sensitive Clearance covers Normal and Sensitive Data. Invalid or ineligible Account/Business Context provides no Effective Clearance. Permission, Scope, Account Context, Direct Deny, Deny Exception, Entitlement and Approval remain independent. Sensitive Clearance never discloses Non-disclosable Security Material and Sensitive classification creates no universal Approval or MFA requirement.

Unknown, missing and invalid classifications are never silently treated as Normal or Sensitive. Optional unclassified fields are omitted; required inaccessible fields fail closed. Non-disclosable Security Material is an independent disclosure boundary, not a third Data Classification Category. Existing authorized issuance, activation, credential-setup and recovery protocols remain independent exceptions to ordinary business-field disclosure and must preserve their own security controls. Credentials, secrets, recovery values, session material and other security material remain governed by independent protocols. Classified Fields/Data Elements have stable identity and Resource binding; technical column/API/label names do not determine identity. A materially changed semantic Data Element must not reuse an old classification identity or inherited access merely because it uses the same technical field name. Derived, calculated, masked and related data require explicit authoritative classification; a lower-classified Derived Result is permitted only under explicitly established safe projection semantics and cannot expose original Sensitive Data.

### 11.17 Classification Authority and Customer Customization (10.02)

Every eligible Data Element has a Development-controlled Baseline Classification tied to stable Resource and Field identity. Runtime administrators cannot modify it. Baseline changes preserve identity, semantics, versions, history and audit. Customer configuration cannot authorize unclassified fields or weaken security-material restrictions.

Each Organization may independently strengthen eligible Normal Data Elements to Sensitive within authorized jurisdiction, but cannot reduce the Baseline, add categories, or create arbitrary Field Definitions. Customer Customization Eligibility is development-defined. An Organization may modify or remove its own authorized additional protection under current authority; removing one configuration cannot remove another applicable protection. Managing another authority's configuration requires explicit current authority. Configuration belongs to an exact Business Entity and legitimate Governing Jurisdiction. Structural-child protection requires explicit Entity and Target applicability and does not automatically cascade. Provider status creates no Customer Classification Management Authority; Provider configuration and migration do not modify Customer configuration. Main Portal context does not confer runtime authority to modify the Development Baseline; Main Portal Platform Authority remains distinct.

Effective protection is the strongest valid applicable Baseline, Resource/Record boundary, Field Definition and authorized Customer/structural configuration. Missing or invalid configuration cannot produce an assumed lower protection outcome. Classification is independent of User Scope; User/Role differences use Clearance and Authorization, not actor-specific downgrades. Channel changes cannot reduce protection. Ordinary Data Access Permission and Sensitive Clearance do not confer Classification Management Authority. Classification management requires current authority, impact review, risk warning/confirmation/audit for significant weakening, configured Group 09 approval where applicable, version validation and stale-request handling. Current effective classification governs new disclosure; historical disclosures and classification evidence are preserved without destructive rewriting. Stale caches, projections and background execution cannot bypass changed protection. Relevant changes revalidate affected requests; unrelated requests are not unnecessarily invalidated. Actor, Reason, Effective Time, Governing Context, Version and Provenance are preserved. Classification Configuration is independently versioned; the Clearance Grant Lifecycle does not apply.

### 11.18 User and Role Clearance, Scope and Composition (10.03)

Use one Central Effective Clearance Resolver supporting Direct User Sensitive Clearance and Role-specific Sensitive Clearance. Normal is the baseline for an eligible Account/Business Context; no Normal Grant is required. Sensitive requires an explicit valid positive Grant. Invalid or ineligible context has no Effective Clearance. Clearance grants no Operation Permission, Scope, Delegation or Management Authority.

Effective Sensitive Clearance is the union of independently valid and fully applicable positive Grants. Direct User and Role sources remain independent; one valid applicable Sensitive Grant satisfies the requirement, and revoking one does not invalidate unrelated sources. Normal is not an override. No Direct Normal Override, negative Clearance Grant or separate Field-specific Clearance Deny system exists. Direct Deny and Deny Exception remain independent.

Controlled boundaries may use development-defined Business Entity, Resource, Operation, Field and Target dimensions. Grants must completely match the Access Context; incomplete dimensions cannot be combined. Arbitrary SQL, scripts and uncontrolled filters are prohibited. Clearance does not reduce Data Classification or expand Business Available Authority Scope or User Assigned Authority Scope. Accounts and Businesses do not share Clearance automatically. Structural-child applicability requires explicit authority; Provider status, Ownership, Mapping, Role names and Administrative Designation create no Clearance.

Each Sensitive Grant has stable independent identity for Governing Entity, exact User/Role, Account/Business Context, classification/applicability, issuer/provenance, lifecycle/validity, version and audit. Issuer is historical provenance, not permanent authority. Role-derived Clearance requires current Role and Assignment; inactive/archived Roles contribute none, and assignment removal suppresses only that source. Role Clearance is independent of Role Permission Selection. Role Copy, Template creation, Template refresh and Role derivation do not transfer Sensitive Clearance automatically. Effective-access impact review includes all affected Role Assignments and independent Clearance sources; When revoking a Clearance Grant leaves another valid applicable Sensitive Clearance source effective, information about the remaining effective source must be made available to the appropriately authorized administrator without disclosing unauthorized data. Customer-owned Clearance remains independent during Provider Migration. Current management authority, context isolation, version integrity, audit, atomicity and concurrency safety are mandatory.

### 11.19 Clearance Management Authority and Delegation (10.04)

Sensitive Data Use Authority, Clearance Management Authority, Clearance Review Authority and Classification Management Authority are independent. A manager need not personally possess Sensitive Data Clearance merely to manage eligible Grants; if the management operation requires protected data, independently validate applicable Data Access Eligibility. Clearance management requires dedicated current effective Management Permission, exact governing and Account Context, target eligibility, current Scope and explicit Grant Authority Ceiling. Sensitive Clearance does not grant authority to grant Clearance; Management Authority does not grant Sensitive Data access. Ordinary User or Role Management Authority does not automatically confer Clearance Management Authority. A proposed Grant cannot exceed the Management Boundary, and incomplete boundaries cannot be combined.

Direct and indirect self-amplification is prohibited, including self-grants, granting to a Role containing the actor, Role assignment/modification, Scope expansion, Delegation and split operations. Evaluate every affected beneficiary and Role Assignment. Assigning a Role containing Sensitive Clearance requires actual Clearance Expansion validation and applicable Management Authority. Clearance Management Delegation exists only for explicitly defined eligible Administrative Capabilities; Operational Delegation does not confer it and redelegation is prohibited. Delegated authority remains within source authority, Scope, duration, target and Grant Ceiling and is revalidated on every operation.

Clearance management uses the Common Operation Integration Contract and operation-specific Reviewer Bindings. A manager need not personally possess Sensitive Data Clearance merely to manage eligible Grants; if the management operation requires protected data, independently validate the applicable Data Access Eligibility. Ordinary User or Role Management Authority does not automatically confer Clearance Management Authority. Customer approval remains optional; Approval cannot supply Management Authority, Scope or Grant Ceiling. Final execution revalidates target, beneficiaries, authority, versions and frozen requirements and applies Decision 09.08-A. Expressly authorized immediate Emergency Restriction must be supported with applicable reason and audit. Post-event Review applies only where configured under the approved Group 09 architecture. Emergency authority cannot authorize unauthorized expansion or bypass restoration requirements. Administrative Lockout Protection, applicable audit, atomicity and concurrency safety remain mandatory.

### 11.20 Clearance Lifecycle and Restoration (10.05)

A Sensitive Clearance Grant has exactly five states: **Active** (authorized completed Grant potentially effective subject to current conditions), **Suspended** (explicit temporary restriction eligible for restoration), **Expired** (End Time reached; terminal), **Revoked** (authorized permanent withdrawal; terminal), and **Terminated** (necessary Subject, Context or fundamental Target Boundary ended; terminal). Active and Suspended are nonterminal. The initial state of an authorized completed Grant is Active. Pending Approval belongs to the independent Request Lifecycle. No Scheduled, Pending, Rejected, Approved or Restoration Review Required Grant state exists.

| Current / Next | Active | Suspended | Expired | Revoked | Terminated |
|---|---|---|---|---|---|
| Active | — | Allowed | Allowed | Allowed | Allowed |
| Suspended | Allowed | — | Allowed | Allowed | Allowed |
| Expired | Prohibited | Prohibited | — | Prohibited | Prohibited |
| Revoked | Prohibited | Prohibited | Prohibited | — | Prohibited |
| Terminated | Prohibited | Prohibited | Prohibited | Prohibited | — |

Exactly eight non-self transitions are permitted: Active → Suspended by authorized temporary restriction; Active → Expired at End Time; Active → Revoked by authorized permanent revocation; Active → Terminated by necessary dependency termination; Suspended → Active by authorized restoration with complete current eligibility; Suspended → Expired at End Time; Suspended → Revoked by authorized permanent revocation; Suspended → Terminated by necessary dependency termination. Expiry and dependency termination are automatic; suspension, restoration and revocation require current authority. Terminal Grants never reactivate and later Grants have independent identity.

Support time-limited and open-ended Grants through authorized Customer validity configuration without universal compulsory expiry, default or maximum duration. End Time is authoritative and independent of background workers; suspension does not pause or automatically extend validity, and an Expired Grant cannot be restored through validity modification. Restoration restores the same nonterminal identity only after current authority, boundaries, validity, Account/Role/Scope/target conditions and the mandatory Restoration Review conditions in §11.20.1 pass; an explicitly Suspended Grant cannot automatically become Active, and authorized modification of a Suspended Grant does not automatically activate it. Restoration Review is an independent durable condition, not a state. Required Restoration Review and current eligibility validation are mandatory in the circumstances defined by the approved Restoration Matrix. Human Approval for the corresponding restoration operation remains independently Customer-configurable under Group 09. Disabling Approval does not waive mandatory Restoration Review or current eligibility validation. An authorized combined restoration operation may satisfy these independent requirements without creating an unnecessary duplicate workflow. Locked, Suspended or Deactivated Accounts have no Effective Sensitive Clearance; Account restoration requires applicable review. Inactive Roles contribute none; Role reactivation requires review. Assignment removal suppresses only that source. Scope loss/regrant requires affected-target validation. Direct Deny, Exception, Permission, Freeze and Account Security remain independent. Permanent Account/Role/Context/Target loss terminates affected nonterminal Grants; unrelated targets remain. Issuer loss and Provider Migration do not alter valid Customer Grants.


#### 11.20.1 Clearance Restoration Matrix

Restoration conditions apply only to the affected User, Role, Grant, Resource/Field applicability, or Target Boundary. They do not restore unrelated sources or broaden authority.

| Condition | Effective result | Restoration requirement |
|---|---|---|
| Temporary ordinary Business Entity ineligibility | Affected Grant source is ineffective while ineligible | Effectiveness may return when current authority, association, Scope, Account Context, applicability and all other conditions are valid; apply any separate durable Restoration Review |
| Account Locked | Affected User receives no Effective Sensitive Clearance | Account restoration plus authorized Clearance Restoration Review for the affected User/Grant |
| Account Suspended | Affected User receives no Effective Sensitive Clearance | Account restoration plus authorized Clearance Restoration Review for the affected User/Grant |
| Account Deactivated | Affected User receives no Effective Sensitive Clearance | Account restoration plus authorized Clearance Restoration Review for the affected User/Grant |
| Account restored | Stored Grant is not automatically effective | Required Clearance Restoration Review and current Permission, Scope, context and security validation |
| Role Inactive | Role-derived source is ineffective; unrelated sources remain | Role reactivation plus applicable Clearance Restoration Review and current Role/Assignment validation |
| Role Reactivated | Role-derived source does not silently revive | Current Role, Assignment, Scope, applicability and mandatory Restoration Review validation; Human Approval, where applicable, remains independently Customer-configurable |
| Role Assignment removed | Source is suppressed only for affected User | Reassignment plus Clearance Expansion and affected-source Restoration validation |
| Role Assignment restored/reassigned | Source does not automatically revive | Current assignment, beneficiaries, Scope, Role state and Clearance Restoration validation |
| Scope loss | Affected target coverage is ineffective | Scope regrant plus affected-target Restoration validation |
| Scope regrant | No automatic restoration of stale authority | Current target, Grant Boundary, Permission, Deny/Exception and Restoration validation |
| Temporary Target ineligibility | Affected Target coverage is ineffective | Current target eligibility and mandatory applicable Restoration validation; unrelated targets remain unaffected |
| Permission removed | Grant cannot authorize the affected operation | Permission restoration does not automatically restore use; revalidate current Permission, Classification, Clearance, Scope, target and Restoration requirements |
| Permission restored | Grant remains subject to current independent conditions | Current effective Permission and all Grant/target conditions must be valid; no stale authority revival |
| Permission Emergency Freeze | Affected operations are immediately ineffective | Main Portal-authorized reactivation plus current Permission, Clearance, Scope, target and security validation; freeze does not create or restore authority automatically |
| Explicit Clearance Suspension | Grant provides no Effective Sensitive Clearance from that source | Authorized Resume/Restore of the same Grant identity with current authority, validity, boundaries, eligibility and configured Restoration Review |
| Expired Grant | Terminal; no Effective Sensitive Clearance | No restoration; later access requires a new Grant identity |
| Revoked Grant | Terminal; no Effective Sensitive Clearance | No restoration; later access requires a new Grant identity |
| Terminated Grant | Terminal; no Effective Sensitive Clearance | No restoration; later access requires a new Grant identity |
| Service Provider Migration | Customer Grant and its historical provenance remain unchanged | No automatic restoration or modification; current Customer authority, context and applicability continue to govern |
| Original Issuer or Delegation authority loss | Completed Entity-governed Grant remains independent | No automatic revocation or restoration; current management is required for any later operation |

Durable evidence must record the affected identity/boundary, prior lifecycle state, cause, Actor/System Cause, Reason, Effective Time, current authority, Restoration Decision, versions and provenance. Login, Role refresh, cache refresh, background execution, approval completion or another indirect path must not bypass restoration conditions. Restoration never revives Expired, Revoked or Terminated Grants and never creates a universal mandatory human approval workflow. An authorized combined Account or Role Restoration operation may satisfy the applicable independent checks without merging their authority domains.
| Operation | Active | Suspended | Terminal |
|---|---|---|---|
| Effective Clearance source, subject to eligibility | Yes | No | No |
| Versioned boundary/validity modification | Yes | Yes | No |
| Suspend | Yes | No transition | No |
| Restore | No transition | Yes | No |
| Revoke | Yes | Yes | No |
| Automatic expiry/termination | Yes | Yes | No |
| Authorized view/history | Yes | Yes | Yes |
| Ordinary runtime hard delete | No | No | No |

Modification is versioned; expansion/extension/open-ended conversion are access expansions, while narrowing/shortening are restrictions. Each retains independent authority and applicable configured approval requirements. Immutable identity/context changes require a new Grant. Modification does not automatically activate a Suspended Grant. Pending/Approved Requests revalidate current authorization and frozen bindings; unrelated requests are not unnecessarily invalidated. Role reassignment requires current assignment and Clearance Expansion validation without creating a universal mandatory human review. Lifecycle changes record actor/system cause, reason, time, version and provenance. Existing terminal states are never rewritten. Terminal Grants/history are retained; atomicity, concurrency, authoritative event ordering and invalid-transition rejection apply.

### 11.21 Data Disclosure, Read/Write and Indirect Exposure (10.06)

Classified-data protection is Backend-enforced across Web, Desktop, Mobile, APIs, jobs and alternate paths; frontend hiding is presentation only, not security enforcement. Validate base Resource and Record Access Eligibility independently. Each operation requires Permission, Scope, Account Context, applicable Classification, Effective Clearance and independent conditions. Read and Write Authority are independent. Sensitive Read requires Read Permission, Clearance and target eligibility; Sensitive Write requires Write Permission, Clearance and target eligibility. Explicit Write-only operations may exist, but cannot disclose protected previous or new values without Read Authority. Where reading is inherently required, the Operation Contract states it. Sensitive classification creates no mandatory human approval.

Every response Data Element is explicitly classified. Optional unauthorized fields are omitted; required inaccessible data fails closed. Nested, related and historical data require independent classification and authorization. Unknown, unclassified and invalid fields are not disclosed. Maintain explicit authoritative writable-field definitions; ordinary atomic mutations reject unknown or unauthorized writable fields, and cannot silently drop unauthorized mutations while claiming full success. Item-level Partial Success is allowed only under an authoritative Operation Contract. Bulk/indirect paths validate every actually affected Record and Field and actual protected Domain Mutation. Search, filter, sort, count, aggregation, autocomplete, related records, errors, validation, derived values and response differences cannot infer unauthorized Sensitive Data. Unauthorized query parameters are not silently treated as valid authorized operations. Safe Derived/Aggregate Results require explicit authoritative classification; they cannot bypass Customer-specific protection or grant access to protected source values.

Reports, Exports and Downloads require authorization at initiation, generation, disclosure and subsequent downloads; generation does not confer Download Authority. Current User authority or independent approved bounded System Authority governs background execution. Caches retain exact context and current protection; stale server/client caches cannot bypass changed Classification/Clearance, logout or account restriction. Previously lawfully delivered independent external copies are not assumed automatically recallable or remotely deletable. Review Authority does not confer Sensitive Clearance. Reviewers may use an authoritative, sufficient and safe Review Summary, Masked Evidence or other approved restricted Review Projection when they cannot access the original Sensitive Values. Frozen Approval Payloads do not create permanent read authority. Where lawful available evidence is insufficient for a valid Review Decision, the decision cannot be accepted. Final execution applies current Classification, Clearance, Reviewer Authority, Frozen Requirements and Decision 09.08-A. Historical records retain current applicable disclosure protection. Credentials and security material remain independently non-disclosable.

Notifications, queued delivery, errors, application logs and other secondary outputs must not reveal unauthorized Sensitive Data or credential material. Preserve necessary security-event and audit evidence; apply the current [Group 12 Notification and Communication](../Groups-01-14/12-Notification-and-Communication-Architecture.md) and [Group 13 Data Governance and Comprehensive Audit](../Groups-01-14/13-Data-Retention-Archival-Historical-Records-and-Data-Disposal-Governance.md) contracts, including their applicable documentary and delivery acceptance conditions.
### 11.22 Future Resource, Field and Approval Integration (10.07)

Every current and future eligible Resource/Data Element integrates through one Common Resource and Field Integration Contract; no competing Classification, Clearance, Authorization or Approval Engine and no duplicate catalogue is permitted. The logical contract includes stable Resource and Field/Data Element identity, meaning and Resource binding, Development Baseline, disclosure eligibility, Customer customization eligibility, Resource/Record boundaries, Read/Write/Operation applicability, Clearance selectors, derived/masked/related semantics, authorization/approval, versions, audit and cross-impact.

After authoritative integration, Customers may configure supported additional protection, User/Role Clearance, boundaries, validity and lifecycle without changing Application Source Code. Customer Customization Eligibility is development-defined. Development Baselines, secret restrictions, jurisdiction, isolation and Provider independence remain protected. Clearance selectors have these exact semantics: **Selected** applies only to explicitly selected eligible Data Elements and boundaries; **Current Eligible Snapshot** applies to the fixed eligible selection established when the Grant is configured; **Explicit Dynamic Eligible** applies to current and future eligible Data Elements only within the expressly authorized governing anchor, supported applicability rules and Grant Ceiling. Legacy or broad Grants must not silently be reinterpreted as Dynamic. Fixed Grants do not automatically include new Fields/Resources/Operations. Dynamic Grants require authorized configuration, anchor, bounded development-defined rules, current Management Authority and Grant Ceilings; Dynamic Clearance never expands Permission, User Scope or Business Authority, and arbitrary executable filters and partial-dimension joining are prohibited. Stable Field identity, meaning and versions survive technical renaming; materially changed semantics cannot improperly reuse existing Clearance. New/changed Data Elements require cross-impact review against Customer configurations, Role/User Grants and Fixed/Dynamic selectors. Retired/ineligible elements permit no new unauthorized access; historical Definitions, Versions and Audit Evidence are preserved. Relevant pending operations are revalidated without unnecessarily invalidating unrelated requests. Missing integration fails closed and never implies Normal or Sensitive authorization.

Eligible Approval-configurable operations use the Group 09 Common Operation Integration Contract, including Reviewer Binding, current Classification/Clearance validation and Decision 09.08-A. Registration is not implementation or runtime acceptance. Physical registration, storage and API design remain deferred.

### 11.23 Integrated Sensitive Data Architecture and Acceptance (10.08)

Permission Category, Data Classification, Effective Clearance, Operation Permission, Scope/ABAC, Direct Deny/Exception, Delegation, Account/session security, Entitlement, Approval and Domain Validation remain independent. Effective Classification is the strongest valid applicable protection; Effective Clearance is the union of fully applicable valid positive Grants. No mechanism bypasses another mandatory boundary.

Backend enforcement covers direct, indirect, related, historical, query, export, cache, job, client and alternate paths. Clearance Management, Classification Management, Review and Data Use Authority remain independent. Grant Ceilings, self-amplification prevention, five-state Clearance lifecycle, eight transitions, Restoration Review, stale-request handling and Group 09.08-A apply. Conceptual Approval, Documentary Acceptance, Implementation Completion and Runtime Acceptance remain separate.

Subsequent Development Acceptance requires exhaustive Resource/Field, disclosure-path and writer inventories; reuse of suitable existing central components without an unnecessary full rewrite; complete Classification/Clearance and Approval/Reviewer bindings; all 50 approved scenarios; complete lifecycle, invalid-transition, restoration, concurrency, fixed/Dynamic selector and future-integration verification; project quality/security/static-analysis/E2E/coverage gates; protected security-test integrity; SSOT/cross-document consistency; and actual workstream completion evidence. Backend application-wide Line Coverage must be at least 90%; Frontend application-wide Statements, Branches, Functions and Lines Coverage must each be at least 90%, using approved scopes, commands and exclusions. Conceptual Approval, Documentary Acceptance, Implementation Completion and Runtime Acceptance remain separate. Physical implementation cannot alter approved concepts without Project Owner approval.


---

## 12. Distributor–Shop business relationships and mapping

### 12.1 Relationship model

Distributor–Shop Mapping is an independent Business Relationship between two existing and eligible CBMS business entities. It is not a structural Parent–Child relationship, ownership hierarchy, Permission, Role, Delegation, or Authorization grant.

A Distributor may have mappings with multiple Shops, and a Shop may have mappings with multiple Distributors. Each party retains its independent Business Identity, ownership, Parent Organization, Service Provider Relationship, and business/tenant data boundary. Mapping does not create, transfer, or modify ownership; change either Parent Organization or Service Provider Relationship; merge data boundaries; grant general access to counterparty information; or automatically expand Business Available Authority Scope or User Assigned Authority Scope.

A Mapping must have its own independent identity and Mapping History. Mapping History, Business Entity Lifecycle History, and the comprehensive system Audit Trail remain distinct record sets. Mapping must not require either party to select or disclose the other party's Parent Organization.

A Distributor–Shop Mapping may be established only between two existing, eligible CBMS business entities. An external business or external identifier alone cannot create the Mapping.

### 12.2 Request initiation and acceptance

Distributor and Shop have equal rights within the Mapping Request lifecycle. Either eligible party may initiate a Request. The initiating party is the **Initiator** and the receiving party is the **Recipient**.

1. An authorized Distributor or Shop initiates a Mapping Request for the intended eligible counterparty.
2. The Request enters **Pending** status.
3. Only the authorized Recipient may accept or reject the Request.
4. Successful Recipient Acceptance directly establishes an **Active** Mapping.
5. Applicable Permission, Scope, central Authorization, Approval, entity-eligibility, validity, and integrity conditions must be satisfied.

No additional Initiator confirmation is required after successful Recipient Acceptance. Distributor–Shop Mapping does not use a Mapping-specific Secret Code, confirmation code, two-code verification process, code exchange, or equivalent additional verification stage.

### 12.3 Mapping Request and Mapping lifecycle states

The complete Mapping Request and Mapping lifecycle contains these seven business states:

| State | Meaning | New Request for the same pair |
|---|---|---|
| **Pending** | Request awaits the Recipient's decision | Prohibited |
| **Active** | Recipient accepted the Request and the Mapping is active | Prohibited |
| **Rejected** | Recipient rejected the Request; the Request is final | Permitted, subject to eligibility |
| **Withdrawn** | Initiator withdrew the Pending Request; the Request is final | Permitted, subject to eligibility |
| **Expired** | Request validity ended; the Request is final | Permitted, subject to eligibility |
| **Deactivated** | Previously Active Mapping is temporarily inactive because an endpoint is not Active | Prohibited |
| **Terminated** | Existing Mapping was permanently ended; the state is final | Permitted, subject to eligibility |

There is no separate Mapping **Suspended** state. These are business lifecycle states and do not prescribe a database structure.

### 12.4 Rejected Request rules

A Rejected Request is final and must never be reopened or returned to Pending. Its identity, decision, and history must be preserved. Rejection does not permanently prohibit a future Mapping between the same Distributor–Shop pair. Either eligible party may initiate a new, independent Request, which requires independent Recipient Acceptance. Rejection must never result in automatic Mapping activation.

A new Request must not reuse or overwrite the rejected Request's identity or history. No additional cooldown, blacklist, request-frequency policy, or permanent blocking rule is introduced by this requirement. Independently applicable platform security and abuse-prevention requirements remain in force.

### 12.5 Withdrawal rules

Only the authorized Initiator may withdraw a Pending Request. A Withdrawn Request is final and must never be reopened. Its history remains preserved. Either eligible party may subsequently initiate a new, independent Request for the same pair, subject to established eligibility and duplicate-prevention rules.

### 12.6 Deactivation and automatic reactivation

An Active Mapping automatically becomes **Deactivated** when either its Distributor or Shop becomes Suspended, Deactivated, or Closed. Deactivation does not change the counterparty's own Business Entity status. Only mappings affected by the relevant endpoint lifecycle change are deactivated; unrelated mappings and business entities remain unaffected.

No new Transaction Exchange may occur through a Deactivated Mapping, and no new Mapping Request may be created for the same pair while a Deactivated Mapping exists. A previously eligible Mapping automatically becomes Active again when both endpoints are Active and all applicable eligibility requirements are satisfied. A Terminated Mapping must never be automatically reactivated.

Deactivation and reactivation events, reasons, and relevant history must be preserved. Automatic restoration must not overwrite a subsequent independent lifecycle decision. Existing lifecycle-operation causation, snapshots, versions, and integrity safeguards remain applicable. A Closed Business may not be inferred to be reactivatable; Business Entity reactivation remains governed by its own lifecycle rules.

Business Entity Closure and Mapping Termination are independently governed operations. Business Entity Closure does not automatically terminate a Mapping, and the mere existence of an Active, Deactivated, or Pending Mapping Request does not by itself prevent an otherwise eligible Closure. When a Distributor or Shop validly becomes Closed, the Mapping effects are governed by this section: each existing Active Mapping involving that endpoint becomes Deactivated; an existing Deactivated Mapping remains Deactivated; a Pending Request remains Pending with its original validity until an independently authorized decision or expiry; and Rejected, Withdrawn, Expired, and Terminated records remain final and unchanged. Closure does not automatically accept, reject, withdraw, terminate, extend, cancel, delete, or otherwise extinguish a Request, Mapping, transaction, pending document, business obligation, or historical record. Mapping Termination, where independently required or desired, must use the authorized Mapping Termination operation. The counterparty's independent Business Entity State, Parent Organization, and unrelated Mappings remain unaffected.

### 12.7 Pending Requests during endpoint inactivity

When either endpoint of a Pending Request becomes inactive, the Request remains Pending until an authorized decision or expiry. It must not automatically become Deactivated or Cancelled. Its original validity period continues without interruption and is neither postponed nor extended.

Acceptance is prohibited while either endpoint is not Active or otherwise ineligible. If both endpoints become Active and eligible before expiry, the authorized Recipient may accept the existing Request. Business Entity reactivation must not automatically accept it. Once validity ends, the Request becomes Expired and cannot be reopened. Duplicate Requests remain prohibited while the existing Request is Pending. Relevant lifecycle events and history remain preserved. No paused or suspended Request state exists.

### 12.8 Mapping termination

Distributor and Shop have independent rights to terminate an existing Mapping through an authorized User. Counterparty consent is not mandatory. Both Active and Deactivated Mappings may be terminated, subject to applicable Permission, Scope, Authorization, and Approval requirements.

Termination must not grant additional access to an otherwise unauthorized or inactive User. A Terminated Mapping is permanently final and must never be reactivated. Eligible parties may subsequently establish a new Mapping through a new, independently accepted Request.

Termination does not change Ownership, Structural Hierarchy, Service Provider Relationships, Business Entity Status, or unrelated Mappings. The termination reason, actor, time, and complete relevant history must be preserved. Existing transactions and business obligations are not automatically cancelled or deleted because of Mapping Termination; they remain governed by their independent business rules.

### 12.9 Request validity and expiry policy

The Main Portal is the configuration authority for Mapping Request validity. The initial configured default is **seven days**, uniformly applicable to all eligible Distributor–Shop Mapping Requests. Business-level validity overrides are not authorized by this decision.

Every Request has a defined validity period governed by the Main Portal policy. The operational period must not be hardcoded. Its absolute expiry date and time are established when the Request is created. Configuration changes apply prospectively to new Requests only; existing Requests retain their original expiry and their validity is neither extended nor reduced. Business inactivity does not pause validity.

Acceptance at or after the expiry instant is prohibited by backend enforcement, regardless of whether a background expiry process has updated stored status. Expired Requests are final and cannot be reopened. A new independent Request may be initiated subject to eligibility. Configuration changes and expiry events must be auditable. Established UTC storage, API timestamp, and regional display standards remain applicable. No additional minimum, maximum, hierarchy, or policy value is introduced here.

### 12.10 Duplicate prevention and pair integrity

For the same Distributor–Shop pair:

- No second Request may be created while an existing Request is Pending.
- No duplicate Mapping may be established while an Active Mapping exists.
- No new Request may be created while a Deactivated Mapping exists.
- Request direction must not bypass duplicate prevention.
- Final Rejected, Withdrawn, Expired, and Terminated records do not permanently prohibit new eligible Requests.
- Every new Request has its own identity and history.
- Historical records must not be overwritten or reused as new Requests.

Concurrency safety, transactional integrity, and server-side enforcement remain required. This section does not prescribe a database schema or technical implementation.

### 12.11 Mapping action authority

| Action | Authorized party |
|---|---|
| Initiate | Distributor or Shop |
| Accept | Recipient only |
| Reject | Recipient only |
| Withdraw | Initiator only |
| Expire | System, according to the established expiry |
| Deactivate | System, according to endpoint lifecycle |
| Reactivate | System, according to approved eligibility and restoration rules |
| Terminate | Either related authorized party |
| Configure Request Validity | Authorized Main Portal User |

Every human action remains subject to applicable Permission, Scope, central Authorization, record-level restrictions, and configured Approval requirements. Mapping itself never confers those permissions.

### 12.12 Transaction Exchange and Receiver Acceptance

Mapping establishes only the authorized Business Relationship and permits eligible exchange under independently applicable business, entitlement, authorization, and security rules.

1. Mapping is not a substitute for Permission or Authority Scope.
2. Both businesses retain their independent data boundaries.
3. Only expressly authorized and necessary information may be exchanged.
4. Receiver Acceptance is mandatory before Receiver-side Operational Posting.
5. Deactivated or Terminated Mappings prohibit new Transaction Exchange.
6. Acceptance of a previously received Pending Document through a Deactivated or Terminated Mapping is prohibited.
7. If the same Deactivated Mapping is validly reactivated, a Pending Document may be accepted only if it remains eligible under all applicable rules.
8. A new Mapping must not revive a previously Terminated Mapping.
9. Pending Documents, prior transactions, and their history must not be automatically deleted.
10. Existing business obligations remain subject to their independently applicable rules.

A new Mapping does not automatically authorize Pending Documents associated with an older Terminated Mapping.

### 12.13 History, Audit, and integrity

Mapping Request History, Distributor–Shop Mapping History, Business Entity Lifecycle History, and the system Audit Trail remain distinct. Relevant identities, actors, decisions, status transitions, reasons, timestamps, and operation references must be retained. Historical operational records remain intact.

This requirement concerns business and system records. It does not authorize recording the historical evolution of business concepts in the authoritative project documentation.

## 12A. GST Taxpayer Profile and GST Registration Architecture

### 12A.1 Purpose and separation

CBMS must support configurable management of GST Taxpayer Profiles, GST Registrations, GSTINs, registered Places of Business, and explicit associations of registrations with eligible CBMS entities and transaction contexts.

Subject to applicable law and verified taxpayer facts, the architecture must support one taxpayer profile with one or multiple registrations; one registration associated with multiple eligible CBMS entities or contexts of the same registered taxpayer; and one CBMS entity/context associated with multiple registrations where legally required or permitted. These are legally constrained capabilities, not unrestricted many-to-many links.

GST Taxpayer Profile, GST Registration, GST Registration Assignment, Business Identity, Owner ID, Business Structure, Business Relationship Mapping, Business Available Authority Scope, User Scope Mapping, and User Permissions are separate concepts. A relationship in one model does not automatically establish a relationship or permission in another.

### 12A.2 GST Taxpayer Profile and GST Registration

A GST Taxpayer Profile represents the actual person or legal entity registered, or intended to be registered, under GST. It is a tax-domain representation of the taxpayer's Legal Identity, not the Professional Identity of a Shop, branch, brand, or portal presentation. It is not an Owner ID, User account, Business Identity, or CBMS entity merely because that entity has a name or owner. The legal person operating Main Portal or a Sub-Portal may have its own profile for its own taxable activities. A customer Organization or other business may have a separate profile. Multiple distinct Professional Identities, such as several Shops, may be associated with the same taxpayer profile and applicable GST Registration(s) where verified legal and GST facts permit. A service-provider relationship does not merge taxpayer identities.

Each GST Registration is an independently identifiable record supporting, as applicable, GSTIN, linked taxpayer profile, State/Union Territory and jurisdiction, legal/trade name, taxpayer type, official status, effective dates, cancellation/suspension dates, Principal and Additional Places of Business, registration certificate, verification source/result/date, and other statutory particulars. GSTIN must be unique within CBMS's GST Registration records. Official status is stored separately from CBMS's internal verification or assignment workflow status.

A taxpayer profile may group multiple registrations for administration, but that grouping must not merge registrations or suppress statutory consequences. Sections 25(4) and 25(5) of the CGST Act treat registrations/establishments covered by those provisions as distinct persons/establishments for GST purposes. CBMS must preserve registration-level separation.

### 12A.3 GST Registration Assignment across CBMS levels

A **GST Registration Assignment** is the explicit, typed association of a GST Registration with an eligible CBMS entity, operational unit, location, or transaction context for a stated GST purpose.

The target is not restricted to Distributor or Shop. Subject to Main Portal applicability rules and legal validation, this capability may be enabled for any supported CBMS level/context, including:
- Main Portal / the legal person operating the Main Portal service-provider business.
- Sub-Portal / the legal person operating that Sub-Portal service-provider business.
- Organization.
- Distributor.
- Shop.
- Shop or another operational location.
- Any future CBMS entity/context expressly enabled by Main Portal.

This list is illustrative, not restrictive, and does not mean every registration may be assigned to every target. Each assignment must be supported by the registered taxpayer's legal identity, lawful business/place-of-business coverage, intended purpose, applicable GST law, and verified registration particulars.

A Main Portal or Sub-Portal GST Registration belongs to the legal person operating that service-provider business for its own taxable activities. It does not become the GSTIN of customer Organizations or their Users. A customer's GST Registration does not become the GSTIN of its Service Provider.

GST Registration Assignment must not be inferred from Owner ID/Ownership Link, Business Structure, parent–child placement, any Business Relationship or Mapping (including Distributor–Shop Mapping), service-provider association, shared User accounts, Business Available Authority Scope, User Scope Mapping, or any other association that does not itself establish GST eligibility. No Mapping type is a shortcut for GSTIN eligibility. Distributor–Shop Mapping has no authority to authorize GSTIN use.

A GST Registration Assignment does not transfer the GST registration, change the registered taxpayer, change Business Identity or ownership, modify Business Structure, create another Business Relationship, widen authority scope, or grant Users permission to view or use the GSTIN.

### 12A.4 Places of Business, cardinality, and effective dates

For each GST Registration, CBMS must represent the Principal Place of Business and Additional Places of Business as recorded by the GST authority. CBMS operational locations may be associated with a GST-registered Place of Business only through an explicit, verified location association. A CBMS location or Mapping does not itself make a location a GST-registered Place of Business.

Subject to legal eligibility, one taxpayer profile may have multiple registrations; one registration may be assigned to multiple eligible entities/locations/contexts of the same registered taxpayer; and one CBMS entity/context may be associated with multiple registrations where State, location, or separate-registration requirements make this valid. A parent-level assignment does not automatically flow to subordinate entities or locations. Any permitted inheritance must be explicit, legally valid, and separately governed.

The official registration effective dates/status period and the CBMS assignment effective period are separate. Each assignment must support effective from/to, status, target context and purpose, linked registration, verification result/source, reason, supporting reference, recorded date/actor, and approval. Conflicts must be detected; a new assignment must not overwrite or erase a previous assignment.

### 12A.5 GSTIN eligibility, verification, and selection

GSTIN eligibility must be determined independently for each proposed GST Registration Assignment. Evaluation must consider the actual registered taxpayer, authoritative registration particulars, relevant State/Union Territory, registered Places of Business, target CBMS entity/context, intended GST purpose, effective period, and applicable law.

Owner ID, shared ownership, Distributor–Shop Mapping, any other Mapping, hierarchy, or service-provider association must not independently establish eligibility. Verification must use authoritative GST sources, including GST Portal taxpayer search and official registration evidence, and record source, result, time, and responsible process/User. A user-entered GSTIN is not automatically verified.

GSTIN selection must consider the CBMS entity and transaction context, validated assignment, registered Places of Business, State/Union Territory, effective period, official status, and applicable GST rules. A configured default must not override statutory requirements. A GSTIN assigned at one CBMS level must not automatically be used by another. If the correct registration cannot be determined, CBMS must require authorized resolution or block the GST-sensitive transaction. The GST Registration used on an issued GST document must be preserved; later assignment changes must not rewrite historical transactions.

### 12A.6 User access and configurability

A GST Registration Assignment does not grant every User of that entity access to the GSTIN. User access requires a valid User–Business association, explicit User Scope Mapping covering the relevant entity/context, the specific GST Permission, and applicable approval.

Viewing taxpayer profiles, viewing registrations, amending records, verifying GSTIN, creating/changing assignments, selecting GSTIN for transactions, and viewing GST Registration History must be independently permissionable. Main Portal governs eligible entity types/contexts, mandatory eligibility and verification controls, permitted assignment patterns, effective-date rules, and approvals. Configuration cannot waive legal eligibility or make one taxpayer's GSTIN available to an unrelated taxpayer.

### 12A.7 GST Registration History

GST Registration History is a dedicated Domain History record set containing only GST Registration and GST Registration Assignment events. It records, as applicable, affected entity/context and registration, previous and new GSTIN/assignment, effective date/time, recorded date/time, reason, actor, approver, and supporting verification/document reference.

It must not contain unrelated events such as User ID or User profile changes. Such events belong in the comprehensive Audit Trail and in a separate User History only if a distinct business need is approved. GST Registration History is preserved throughout the lifetime of the relevant business context. It may be removed only through authorized permanent disposal of that business, or narrowly treated where a verified mandatory legal exception requires targeted personal-data erasure under Group 13 §13.10; non-affected history and essential lawful evidence remain preserved. Multiple appropriately authorized Users may view it under separate History permissions. It is not the Audit Trail.

### 12A.8 GST legal and policy boundary

CBMS's GST capability supports information, configuration, validation, and transactions. It does not itself grant GST registration, conclusively decide legal eligibility, or replace the GST Portal, statutory filings, or professional tax advice. The design baseline must account for CGST Act Sections 25(1), 25(2), 25(4), and 25(5), and applicable CGST Rules governing separate registration for multiple places of business within a State/Union Territory. Current law and official GST Portal procedures must be rechecked before implementation.

Official references:
- [CGST Act, Section 25 — CBIC Tax Information Portal](https://taxinformation.cbic.gov.in/content-page/explore-act/1000294/1000001).
- [CBIC consolidated CGST Rules, including Rule 11 amendment for multiple places of business](https://cbic-gst.gov.in/pdf/amended-01012022-CGST-Rules-2017-Part-A.pdf).
- [GST Portal Manual — Search Taxpayer using GSTIN/UIN](https://tutorial.gst.gov.in/userguide/taxpayersdashboard/Search_Taxpayer_manual.htm).
- [GST Portal Manual — Apply for Registration](https://tutorial.gst.gov.in/userguide/registration/Apply_for_Registration_Normal_Taxpayer.htm).

---

## 13. Business Entity Lifecycle and State Management

### 13.1 Scope and separation

Business Entity Lifecycle governs the operational existence and state transitions of Sub-Portals, Organizations, Distributors and Shops. Apply the common six states and transitions in §§13.2–13.3 to Sub-Portals under §13.11. The Parent–Child cascade rules in this section apply only to the Customer Business Structure relationship Organization → Distributor / Shop. They do not apply to Main Portal → Sub-Portal, Sub-Portal → Customer Service Provider relationships or Business Mappings. Main Portal protected installation remains governed by Group 04 INS, not this lifecycle.

The following lifecycles are separate but explicitly related where a rule defines an effect:

- Business Entity Lifecycle.
- Structural Parent–Child Cascade Lifecycle.
- Business Relationship / Mapping Lifecycle.
- Subscription Lifecycle.
- User Account Lifecycle.
- User–Business Association Lifecycle.
- Authentication Credential / Authenticator Lifecycle.
- Archival Lifecycle.

A change in one lifecycle must not silently change another. A defined cascade is permitted only where this section expressly states it. Ownership Registry information and Ownership Change History have no operational lifecycle and are independent of these states (§5.3).

### 13.2 Business Entity operational states

The common operational states are:

| State | Meaning |
|---|---|
| Draft | Entity creation has begun, but required creation or validation conditions are not complete. |
| Pending Verification | A required verification is outstanding. |
| Active | Entity is operational and may participate in applicable activities, subject to Subscription, authority, authorization, and other rules. |
| Suspended | Entity is temporarily restricted under an authorized suspension operation. |
| Deactivated | Entity's regular operation has been disabled. Reactivation may be permitted through an authorized operation. |
| Closed | The entity has been formally closed. It is terminal for normal operations and cannot be ordinarily reactivated. |

Not every entity must pass through every state. Pending Verification applies only where a verification is required. A Distributor or Shop must have exactly one Parent Organization from creation as already established in Sections 3 and 5; it must not remain unassigned while in Draft or any later state.

Archived is not a Business Entity operational state. Archival is a separate preservation lifecycle governed by Section 17. A Closed entity may have its records and files archived without replacing its Closed operational state.

### 13.3 State transition controls

Every state transition must be explicitly authorized and satisfy the applicable Main Portal governance, policy, validation, approval, and operational preconditions.

The common transition model is:

- Draft → Pending Verification, when verification is required.
- Draft → Active, when no separate verification is required and all creation conditions are satisfied.
- Pending Verification → Active, after successful verification and all other activation conditions are met.
- Draft → Closed and Pending Verification → Closed, through authorized pre-activation closure under §13.9; no artificial activation or proof.
- Active → Suspended, Deactivated, or Closed, through the applicable authorized operation.
- Suspended → Active, Deactivated, or Closed, through an authorized operation.
- Deactivated → Active or Closed, through an authorized operation.
- Closed → no ordinary reactivation. Any exceptional correction or reopening requires an explicit Main Portal-authorized exceptional process, a recorded reason, and preserved history; it must not be treated as routine reactivation.

A state change must record its reason, actor or system process, relevant authorization and approval, effective time, recorded time, and Lifecycle Operation reference.

### 13.4 Parent Organization suspension and deactivation cascades

Within the Customer Business Structure, an Organization is the direct Parent of its Distributors and Shops. The following cascade behaviour is mandatory:

**Organization Suspended:**
- Every direct child Distributor and Shop that is Active must become Suspended by the same Parent-Caused Lifecycle Operation.
- A child that was already Suspended remains Suspended; its pre-existing suspension is not treated as newly caused by the Parent operation.
- A child that was already Deactivated or Closed remains in that state.
- Every Active Distributor–Shop Mapping involving a child that is suspended by this operation becomes Deactivated.
- The other endpoint of a cross-Organization Mapping is not itself suspended merely because its counterparty's Parent Organization is suspended.

**Organization Deactivated:**
- Every direct child Distributor and Shop that is not already Deactivated or Closed must become Deactivated by the same Parent-Caused Lifecycle Operation. This includes a child that was Active or Suspended before the Parent operation.
- A child already Deactivated or Closed remains in its pre-existing state and must not be treated as changed by the Parent operation.
- Every existing Active Distributor–Shop Mapping involving a child that is deactivated by this operation must become Deactivated. Pending Requests retain Pending status and their original expiry; Rejected, Withdrawn, Expired, and Terminated records remain final and unchanged.
- If a Mapping connects to an endpoint under another Organization, only the Mapping relationship changes. The remote Distributor or Shop and its Parent Organization remain unaffected.

Parent suspension or deactivation does not transfer ownership, change Legal Identity or Professional Identity, terminate unrelated business entities, or merge data boundaries.

### 13.5 Child suspension or deactivation

A Distributor or Shop being Suspended or Deactivated must not change the State of its Parent Organization or any sibling Distributor or Shop.

When a Distributor or Shop becomes Suspended or Deactivated, only an existing Active Mapping involving that endpoint becomes Deactivated. Pending Requests retain Pending status and their original expiry, subject to authorized decision or expiry. Rejected, Withdrawn, Expired, and Terminated records remain final and unchanged. These relationship changes affect only the mappings involving that particular endpoint; other mappings of the remote endpoint remain unchanged.

Examples:

- Deactivating Distributor D1 does not deactivate its Parent Organization or any Shop. Only D1 and the Mappings involving D1 are affected.
- Deactivating Shop S1 does not deactivate its Parent Organization, any Distributor, or another Shop. Only S1 and the Mappings involving S1 are affected.
- Deactivating one Shop does not deactivate another Shop merely because they share the same Parent Organization.

### 13.6 Lifecycle Operation Snapshots

Before a Parent-Caused Cascade or another multi-entity Lifecycle Operation changes any state, CBMS must capture an immutable Lifecycle Operation Snapshot.

The snapshot must record, as applicable:

- Unique Lifecycle Operation ID and Snapshot ID.
- Parent Organization and every affected direct child entity.
- Each entity's exact pre-operation state.
- Each affected Distributor–Shop Mapping and its exact pre-operation state.
- Parent identifiers and relevant structural relationships.
- Where relevant, Owner ID Sets as historical context only; ownership information is not restoration eligibility and the snapshot must never overwrite a later authorized Ownership Change (§5.3.1).
- Which entities and relationships were actually changed by the operation and which were already in their prior state.
- The operation type, reason, initiating actor/system process, approval reference, effective time, recorded time, and state/version references required to prevent an obsolete restoration.

The snapshot is a state record for a particular operation. It is not a substitute for a complete database backup, Domain History, or Audit Trail. It must be immutable and retained according to the approved Business Entity Lifecycle History and archival rules.

### 13.7 Reactivation and exact restoration

When an Organization is reactivated after a Parent-Caused Suspension or Deactivation, CBMS must use the snapshot associated with that exact Parent operation.

- Restore only the child entities and relationships that were actually changed by that operation.
- Restore each changed entity to its recorded pre-operation state, not indiscriminately to Active.
- An entity that was already Deactivated or Closed before the Parent operation must remain Deactivated or Closed.
- A child that was already Suspended before a Parent Suspension must remain Suspended after the Parent is reactivated.
- For snapshot-based restoration of a Mapping changed by the same operation, validate the recorded pre-operation state, current endpoint eligibility, operation causation and version. A snapshot must not override later independent Mapping decisions.
- Pending Requests are never automatically accepted, and Rejected, Withdrawn, Expired and Terminated records are never revived. A Mapping that was already Deactivated is not blindly restored from the Parent snapshot. Independently evaluate every affected Deactivated Mapping against §12.6: automatic reactivation requires both endpoints currently Active and eligible and must respect applicable causation/version safeguards. Do not substitute a snapshot-based eligibility rule for the independent Mapping lifecycle.
- A later independent state change must never be overwritten by an older snapshot. State/version and operation-causation checks must be performed before restoration.

The restoration must reference the original Lifecycle Operation and Snapshot. A new restoration event is recorded; the original operation and its snapshot are never rewritten.

### 13.8 Lifecycle operation consistency and failure handling

A Parent-Caused Cascade is one controlled logical operation. CBMS must not report the operation as successfully completed while only a subset of its required child and relationship changes have been completed.

The implementation must provide transactionally consistent or equivalently reliable operation orchestration, concurrency protection, idempotent retries, and failure recovery. Conflicting lifecycle changes must be controlled while a cascade or restoration is in progress. A retry must not duplicate History/Audit events or incorrectly apply the cascade twice. The exact technical mechanism is an implementation matter, but the resulting business state must not be partially or ambiguously completed.

### 13.9 Closure preconditions

Deactivation and Closure are different operations.

**Approved pre-activation closure (AR-03).** For Sub-Portal, Organization, Distributor and Shop, apply the two additional transitions in §13.3 only to a committed valid Business Entity. Cancel uncommitted preparation through its existing authorized operation, release safe reservations under §14.5-A, and retain required evidence; do not create an entity merely to close it. A committed Draft or Pending Verification entity may be Closed with recorded reason, exact current authority, applicable approval, current state/version, existing closure/preservation/obligation and child/continuity prerequisites; never fabricate verification or activation. Fence outstanding creation/verification attempts and normal operations at the effective cutoff, reconcile uncertain outcomes, preserve identity, ownership, history and external evidence. Apply existing §12.6 Mapping effects and independent subscription, account, financial and storage rules. Entity closure does not automatically terminate accounts, cancel subscriptions or remove designation; preserve designation/account history and apply existing §15.12 lockout and replacement requirements to independent account retirement. No new designation-retirement exception is established. Main Portal protected installation is unaffected.

An Organization must not be moved to Closed while any direct Distributor or Shop child remains in a non-Closed operational state. Each child must first be individually resolved and Closed through its own authorized lifecycle operation. Organization Closure is subject to all independently applicable approved business requirements, authorization, approval, validation, integrity, atomicity, concurrency-safety, and transactional requirements. The existence of an Active, Deactivated, or Pending Distributor–Shop Mapping or Request does not by itself prevent an otherwise eligible Business Entity Closure. Business Entity Closure does not automatically terminate a Mapping; any Mapping Termination that is independently required or desired must use the authorized Mapping Termination operation. Mapping effects after an eligible Distributor or Shop becomes Closed are governed by §12.6 and do not silently close the counterparty, its Parent Organization, or unrelated Mappings.

Individual Distributor and Shop Closure remains an independent Business Entity Lifecycle Operation. It is not an Organization Closure, does not silently close the Parent Organization or sibling entities, and does not automatically terminate the endpoint's Mappings. When the individual endpoint validly becomes Closed, §12.6 governs the resulting Mapping effects. Closure does not automatically accept, reject, withdraw, terminate, extend, cancel, delete, or extinguish Pending Requests, existing transactions, pending documents, business obligations, or historical records.

Closing a Parent Organization does not silently create ownership transfers, change the structural Parent of a child, or erase child records. Organization Closure does not silently close its direct children; each child must satisfy its own applicable Closure requirements. The closure operation must preserve the structural and relationship history required to understand the closed business.

### 13.10 Lifecycle History, Mapping History, and Audit Trail

Business Entity Lifecycle History is a domain-specific History record set for the lifecycle of a particular Organization, Distributor, or Shop. It records that entity's own state changes and relevant Parent-Caused effects, including the Lifecycle Operation reference and snapshot reference. It must not contain unrelated User, Subscription, GST, or other domain events.

Distributor–Shop Mapping state changes remain in the specific Mapping's Domain History. The comprehensive Audit Trail separately records the initiating operation, cascade scope, affected objects, authorization, approvals, snapshot creation, state changes, restoration, failures, retries, and outcomes. Snapshot, Domain History, and Audit Trail remain separate records with separate purposes and access controls.

### 13.11 Sub-Portal independent operational lifecycle (approved)

Apply §§13.2–13.3 to the exact Sub-Portal, with Main Portal-authorized lifecycle operations and applicable current authority, reason, proof, configured approval, version, integrity and audit. Draft denotes authorized preparation, not permission to commit an incomplete Business Entity or expose access; IAP.R013–R014 require all mandatory records at creation. Pending Verification applies only to an actual required entity verification; it is independent of User Account Pending Verification. Activation requires applicable validated entity and administrative readiness; commercial activation remains independent. No additional setup or readiness state is created.

| Current state | Permitted next states | Sub-Portal effect |
|---|---|---|
| Draft | Pending Verification, Active, Closed | Authorized preparation or valid creation; committed entity may close under §13.9; no premature serving |
| Pending Verification | Active, Closed | Required verification for activation; independently eligible pre-activation closure under §13.9 |
| Active | Suspended, Deactivated, Closed | Restrict exact Provider operations and current access as applicable; closure subject to continuity and preservation |
| Suspended | Active, Deactivated, Closed | Revalidate current eligibility on restoration; no blanket grants or account restoration |
| Deactivated | Active, Closed | Revalidate current eligibility; no blanket grants or account restoration |
| Closed | None ordinarily | Terminal normal operation; only the existing exceptional correction rule in §13.3, not routine reactivation |

The Provider state and Service Provider Subscription, User Account, role, scope, host, communication and Support lifecycles remain independent. For suspension/deactivation/closure, fence ineligible Provider operations, current sessions/access, sender/route/host applicability and stale work at their owning contracts; preserve independently eligible restricted remediation, continuity and historical access only under existing authorized purpose boundaries. Do not automatically change Customer Organizations, Distributor/Shop states, mappings, Customer Accounts, subscriptions, ownership, identity or financial records. No Customer cascade or snapshot-based mass restoration; §13.4–13.7 remain unchanged for the Customer structural path. Restore only current eligible Provider operations after current validation; do not automatically restore revoked credentials, roles, subscriptions, domains or customer access. Provider closure requires resolution of applicable continuity, migration, pending obligations and preservation prerequisites under §§14.10-A,16,17, Groups 11–15 and the White Label supplement; no automatic customer transfer, cancellation or debt reassignment. Record actual effects, reasons, actor, effective/recorded times, history and audit; coordinate concurrency and uncertain outcomes under §13.8. See §15.15 SPI.R017 for initialization/readiness allocation.

---

## 14. Subscription, Plans, Entitlements, and Billing

### 14.1 Commercial Account and Service Provider boundary

A Commercial Account belongs to exactly one authorized Service Provider commercial context (Main Portal Direct or one Sub-Portal). It identifies the contracting and billing relationship; it may have multiple historical, current or future commercial arrangements, subject to §14.1-A. Commercial Account, Subscription Subject, Purchaser, Billing Party, Payer, Seller, Invoice Issuer, Collector and Beneficiary are independently identified. No such authority, liability or identity is inferred from User identity, Ownership, structural hierarchy, Provider relationship or Mapping. A Commercial Account is not an Owner ID, User Account or Business Entity. Migration is governed by §14.10-A; historical accounts and liabilities are not silently transferred.

### 14.1-A Subscription Families and Capacity (11.01, 11.14)

Exactly two initial Base Plan Families are supported: Service Provider (Subscription Subject: Sub-Portal) and Customer (Subscription Subject: Organization). Dealer is Shop, not a separate Business Entity or subscription family. No independent Shop or Distribution Unit Base or Add-on Subscription is permitted. Each family supports multiple independently configurable and versioned Base Plan Products. At most one effective Base Subscription per Subject is permitted; historical and scheduled arrangements must not create effective overlap. Service Provider Customer Capacity governs eligible Organizations; Customer Business Unit Capacity is independent and does not include Organization-count entitlement. Each Distribution Unit and Shop consumes one allocation in the same combined pool, allowing any eligible combination within capacity. Business Unit is a commercial counting concept, not an entity, hierarchy level, account context or user type. Where applicable, creation of an eligible new Organization under a Provider consumes its Provider Customer allocation; creation of eligible Distribution Units/Shops consumes the Organization’s combined Business Unit allocation. Customer Plans do not govern Organization creation. Provider and Customer subscriptions and commercial liabilities are independent. No further family is authorized without Project Owner approval.

### 14.2 Plan Catalogue and versioning

Plans and Add-ons are configuration-driven. The Main Portal exclusively governs creation and publication of Service Provider Plans and platform commercial guardrails; authorized Service Providers may define and publish their own eligible Customer Plans, prices and offers within explicit Main Portal-governed agreements and commercial authority. Main Portal Direct may define eligible Customer offers under its authority. Actual executable business semantics remain Development-controlled. Use the single Product and Price architecture in §14.2-A.

### 14.2-A Product, Price Book and Commercial Policy Versioning (11.03)

Use one Database-driven Commercial Product Catalogue for Base Plans and Add-ons; no family-specific duplicate Product, billing or entitlement engine. Every Product has stable identity, an independent version, applicable family, eligible features/modules, typed entitlements, capacity, compatibility and supported commercial terms. Development defines supported capabilities and calculation methods; runtime administrators configure only supported values.

A Product may have multiple eligible Prices. Product, Price Book, Price Version and Commercial Policy Version are independent stable identities. A Price defines currency, amount, billing interval, effective period, eligibility, applicable Product/version and commercial context. The backend resolves the authoritative Price from applicable governance and eligibility; missing, invalid or conflicting mandatory configuration fails safely rather than choosing an arbitrary price or assuming free/unlimited. Client-proposed prices are not authoritative. Commercial Policies define supported pricing, revenue, allocation and other commercial rules; no arbitrary executable scripts. Provider agreement and pricing authority follow §14.12.

Published contractual definitions are immutable. A substantive change creates a new version; new versions do not silently change existing contracts. Every accepted commercial transaction retains the exact Product, Price, Commercial Policy, Agreement versions, quantity, amount/currency, tax basis, eligibility/terms, calculation and allocation references in an immutable snapshot. Maintain historical version and financial provenance. Renewal and Amendments use separately eligible and accepted terms. Catalogue availability is independent from existing contractual validity.

#### 14.2-A.1 Catalogue governance

The Catalogue Lifecycle (Base Plan, Add-on Product, Price Book and Commercial Policy) uses Draft, Active, Inactive and Archived (§14.14-B). Draft is unpublished and unavailable for purchase; Active allows eligible new sales only with applicable valid versions and authority; Inactive temporarily blocks new sales; Archived is terminal. Publication of a new Draft Version does not change the existing Active definition into Draft. Version Publication has its own Draft, Published and Discarded lifecycle. Draft is unpublished working content; Published is the immutable finalized contractual version; Discarded is an abandoned unpublished version. Published and Discarded are terminal publication states. Publication is not indefinite eligibility. Published contractual content remains immutable; eligible noncontractual friendly metadata may change without altering stable identity or commercial meaning. Copy creates an independent identity, not copies of contracts, financial history or authority. Deactivation/archival does not automatically cancel, suspend or expire accepted valid subscriptions. Renewal, amendment and pending purchases revalidate applicable current authority and frozen terms under §11.13-A; never silently reprice. Reactivation requires current applicability, current price/effective-period and authority checks; it does not revive expired prices or bypass restrictions. Archival/significant restrictions require impact assessment, confirmation and audit. Ordinary runtime hard deletion is prohibited. All operations follow §§14.14-B–D.

### 14.3 Subscription and Organization-wide coverage (11.02)

A Subscription applies an accepted Plan Version to its explicit Commercial Account and Subscription Subject for a defined term or renewal arrangement, retaining start, end/renewal, billing, applicable Add-ons and commercial conditions. Customer Subscription Coverage is Organization-wide: it covers the Organization and all eligible existing and future structural Distribution Units and Shops. Eligible newly created Business Units receive coverage automatically, subject to purchased capacity, applicability, entitlement and independent authorization; no mandatory per-unit commercial assignment is required. Coverage does not arise across Organizations through Ownership, Parent–Child placement, User association, Service Provider relationship or Business Mapping. Mapping grants no entitlement. Organization-wide coverage does not grant administration authority or make every Module available to every Entity Type. Disabling a Module does not release Business Unit Capacity. Provider and Customer entitlements remain independently governed.

### 14.3-A Add-on Types, compatibility and purchased validity (11.05)

Capacity, Feature, Usage and Service Add-ons use the same Product, Billing and Entitlement foundations and have stable versioned definitions. Each may provide one or more eligible entitlements; packaging cannot enable unsupported features. An Add-on explicitly identifies eligible family/families, Product/version compatibility, permitted quantities, quantity limits, stackability, supported composition, effective validity, billing and cancellation. Boolean entitlement duplication produces no additional entitlement; additive capacity increases only by its approved composition. Customer Add-ons belong to the Organization Subscription context and apply across the Organization and its eligible structural Business Units. This is not entity-to-entity transfer and requires no per-unit assignment or subscription. No Add-on entitlement crosses independent Organizations through Mapping, Ownership, structure, User or Provider association. Provider and Customer Add-ons remain independent.

Subscription-dependent Add-ons require an eligible Base Subscription. An explicitly eligible independent one-time service may have separate accepted service terms; it cannot bypass unrelated Base Subscription or Module requirements. Each purchased Add-on has its own effective start and validity. Recurring Add-on renewal normally aligns with the Base Subscription cycle; other supported arrangements require explicit accepted terms. Proration only under applicable policy. Cancellation normally takes effect at the next Renewal boundary; immediate cancellation requires explicit approved policy and applicable financial adjustment. Purchased Add-on state and Catalogue state are independent; effective entitlement requires compatibility, own validity and any required eligible Base Subscription. Temporary restriction of a Base Subscription need not mutate stored Add-on state. Revalidate every purchased Add-on at plan change: compatible Add-ons continue on accepted terms or separately accepted changes; incompatible or redundant Add-ons require explicit resolution (including applicable credits/refunds), without unauthorized duplicate entitlement or double charging for included features. Capacity reductions or expiry do not automatically delete data or close/terminate entities or accounts. Apply §14.5-A. Add-on lifecycle is in §§14.14-B–D.

### 14.4 Effective Entitlement and Module availability (11.04, 11.06)

The Central Effective Entitlement Resolver determines eligible effective entitlements from current Subscription lifecycle, immutable accepted contractual terms, applicable Trial/Grace Policy, compatible valid Purchased Add-ons, authorized Commercial Overrides, Organization-wide coverage where applicable, supported composition, actual validity, usage/capacity and independent Development applicability and global restrictions. It does not grant Authentication, Permission, Scope, Delegation, Direct Deny Exception, Sensitive Clearance or Approval. An eligible override has explicit authority, target, scope, composition, reason, validity and audit. No override bypasses supported applicability, global restrictions or security. Missing or invalid configuration fails safely.

| Subscription State | Effective commercial treatment |
|---|---|
| Pending Activation | No operational Subscription Entitlement before eligible Activation |
| Trial | Applicable approved Trial Entitlements |
| Active | Applicable accepted contractual Entitlements |
| Grace Period | Entitlements/restrictions under applicable Grace Policy and remaining validity |
| Suspended | Applicable approved suspension restrictions; no unrestricted access assumption |
| Cancelled | No effective Subscription Entitlement |
| Expired | No effective Subscription Entitlement |

Necessary independently authorized account-management, security, recovery, purchase, renewal and commercial-management operations are not ordinary subscription entitlement. Use server-authoritative effective time, independent suspension causes, current restoration eligibility, and no unauthorized overlap. All applicable clients, APIs, jobs, exports, bulk and alternate paths use the common backend authority, with field protection and operation integration under §§11.6–11.23.

#### 14.4.1 Module Catalogue and configuration

A Module has stable identity, version/semantics, dependencies and Development-defined applicability to one or more supported Entity Types (§3.81). Runtime configuration cannot extend unsupported applicability or create executable functionality. Distinguish core availability, commercial Modules and Features. Main Portal controls global availability by supported type; no lower-level grant bypasses a global restriction. Subscription and compatible Add-ons are the primary entitlement source; Main Portal may govern explicit per-entity inherit/grant/restrict overrides, including complimentary grants, with target, scope, reason, validity and audit. Removing an override restores the underlying eligible result, subject to current restrictions. Provider authority is limited to its authorized Customer commercial offerings and does not grant Customer-internal administration. Authorized Customer-local configuration may enable/restrict eligible Modules at Organization or Business Unit level, with explicit scope, inheritance and future-unit behavior; it cannot enable unsupported, unpurchased or globally restricted functionality. Module, Feature, commercial usage and capacity applicability remain distinct; no mandatory individual Business Unit license. Disablement preserves data, stored grants, configuration and history; restoration checks current independent eligibility. New Modules do not silently enter accepted historical contracts except explicitly accepted bounded future-inclusive terms. Semantic changes require version and cross-impact review.

The independently registered Boolean Features `domain.custom` and `branding.custom` follow [Domain and White Label Governance, §3](CBMS-Domain-and-White-Label-Governance.md#3-registry-configuration-and-entitlement-governance). Domain eligibility is limited to the owning Sub-Portal or Organization; Customer coverage does not authorize Distribution Unit or Shop hostnames. Eligible Shop presentation is Organization-governed with explicit registered applicability and no independent subscription or new commercial family. No product, price, default grant or contract is silently amended.

#### 14.4.2 Resource–Action–Permission integration

Use §§9.5 and 11.6–11.23, with independent stable Module, Resource, Action and Permission identities (UUID v7). Database-driven catalogues are authoritative; each Resource defines its valid supported Actions, not a Cartesian product. Resource/Permission applicability may narrow but not improperly expand Module applicability. Development registers executable supported operations and their scope, delegation, deny, approval, clearance and protection eligibility; runtime configuration cannot invent executable actions. Dynamic administrative UI, roles and templates consume registered definitions without automatic grants to existing Users, Roles or Templates. Friendly label changes preserve identity; substantive semantic changes require versioning, history and impact review. Permission Category and Data Classification remain independent. Register new modules through the same backend, operation and field/data protection contracts; no module-specific independent entitlement, authorization or approval engine. No commercial purchase changes Ownership, Mapping, Account Context, structural relationships, Permission, Scope, Delegation or Clearance.

### 14.4-A Typed Entitlement and unified Storage (11.03, 11.06)

One Database-driven Entitlement Catalogue and central Resolver define stable identity, family/context, semantics, unit, type, aggregation, measurement, Add-on eligibility, version and enforcement. Supported types: Boolean, Integer, Decimal and Controlled String. Each uses explicit supported Additive, Maximum, Boolean, Exclusive or Authorized Replacement composition. Zero, positive finite, Unlimited, Not Applicable and Missing/Invalid are distinct; Missing/Invalid never means Unlimited. Unlimited is not a security or applicability bypass. No arbitrary executable runtime calculation.

Commercial quotas must be reliably measurable, attributable to the commercial subject, enforceable and understandable to the customer. CPU, RAM, Disk I/O, database connections, queue workers, internal backups, system logs, internal caches/indexes, technical overhead and VPS infrastructure resources must not be used as customer-facing Subscription entitlements, quotas or limits. Internal infrastructure monitoring, hosting cost allocation and optimization are separate deferred topics. Future usage services require verified measurement, attribution, enforcement and customer-facing semantics before activation.

Unified customer-facing Storage Capacity combines independently measured logical customer-attributable Database Data and File Data in a common byte-based unit. Never use shared physical database size as per-customer measurement. The exact logical measurement method is deferred technical design; establish deterministic definitions and verified accuracy before enforcement, not estimate-based restrictions. Base Plan and compatible Storage Add-ons compose under their approved rule. The Organization and eligible Business Units share this capacity. Provider-owned eligible data and Customer data are separate; no double counting merely because a Provider serves a Customer, and no duplicate counting of the same logical data without an approved measurement basis. Exclude infrastructure overhead. Retained archives continue to count and closure/termination does not automatically release retained storage. Persistent usage never resets on Renewal or Migration. Create/update/delete reflect authoritative measurements; all modules integrate with the same measurement and enforcement foundation. At a limit, restrict eligible storage growth under policy; no whole-application shutdown or automatic deletion, and do not improperly block eligible non-growing reads, security, integrity, cleanup, renewal or upgrade. Use atomic reservations, concurrency-safe allocation/release, duplicate prevention, failed-operation handling and reconciliation.

### 14.5 Usage Limits and enforcement

Every usage limit specifies measured activity/resource, attributable scope, unit and aggregation, window, limit/warning threshold, enforcement mode, overage, reset/carry-forward/renewal semantics. Hard Limit, Soft Warning and Authorized Overage are supported only with explicit semantics; no unaccepted extra charge. Persistent allocation and period-based metered usage are distinct. Backend validates all relevant writes and actual use; client values are not authoritative. A limit must not silently delete, corrupt or transfer existing data. Development defines supported measurable resources, runtime configures eligible values.

### 14.5-A Capacity Lifecycle and Over-allocation (11.06)

Track purchased, used, reserved and available capacity separately. Provider Customer Capacity and Customer Business Unit Capacity remain independent. Committed valid Draft, Pending Verification, Active, Suspended and Deactivated Business Entities consume applicable entity capacity; terminal Closed releases the applicable entity allocation. User Accounts in Pending Verification (pending activation under the approved Account lifecycle in §15.12), Active, Locked, Suspended and Deactivated consume applicable User Capacity; terminal Terminated releases it. This does not introduce a new Account State. Temporary restriction does not release recoverable capacity. Desktop capacity follows the approved Group 04 device rules: successful activation consumes capacity; failed activation does not permanently consume. Retained storage remains measured independently of entity/account closure. Persistent allocations do not reset at renewal.

Before accepting a capacity reduction and again at scheduled effect, assess actual allocation and usage. Applicable authorized policy may reject a reduction below usage or allow a controlled Over-allocation transition. Over-allocation is derived, not a lifecycle state. Restrict new eligible growth while over-allocated unless expressly authorized; existing operations follow the accepted transition policy. No arbitrary victim selection, account termination, entity closure, deletion or unaccepted charge. All allocation paths use central backend checks, atomic reservation/commit/release, duplicate prevention, reconciliation and concurrency-safe failed-operation recovery.

**Approved pre-activation capacity boundary (AR-04).** Uncommitted form/preparation alone consumes no entity capacity; reserve only for an authorized applicable allocation operation, bound to exact subject/pool/attempt and operation-specific finite validity. At successful atomic creation commit convert reservation to consumption exactly once, including valid committed Draft/Pending Verification; never count the same allocation in both. Available finite capacity is max(0, effective authorized capacity minus consumed minus reserved); report any excess separately. Preserve missing/zero/unlimited/not-applicable distinctions and current over-allocation policy. Release on confirmed rollback/cancellation/noncommit or eligible expiry only after authoritative noncommit and no unresolved external effect; uncertain commit remains fenced/reserved until reconciled. Restart/retry does not lose or duplicate reservations. Verification/proof expiry alone does not release committed entity/account usage; release entity allocation only on valid closure, User allocation only on eligible termination, retained storage independently. Apply the existing central capacity mechanism to §14.8 initial Trial and first User allocation; no additional pool.

### 14.6 Subscription lifecycle states (11.08)

| State | Meaning |
|---|---|
| Pending Activation | Created but activation prerequisites are not yet effective |
| Trial | Eligible approved trial active within its original/authorized extended validity |
| Active | Eligible paid or otherwise accepted contractual term effective |
| Grace Period | Applicable configured grace window effective; policy controls entitlements |
| Suspended | Independent authorized suspension cause restricts entitlement; validity continues |
| Cancelled | Authorized cancellation effective; terminal |
| Expired | Applicable final validity ended; terminal |

Initial Pending Activation; only §14.14-B transitions are permitted. Past Due is an Invoice condition, not a Subscription State. Auto-renewal setting and scheduled cancellation instruction are independent and neither is a State. Trial-to-Active is the approved Paid Conversion transition; preserve distinct Trial and paid contractual history. Renewal uses a new logical Subscription instance and immutable term, not terminal revival or Grace-to-Active transition. Purchased Add-ons have a separate lifecycle with their own validity (§14.14-B).

### 14.6-A Grace Period, suspension and restoration (11.08)

Grace availability, duration, start, cutoff and eligible entitlements/operations are configurable under authorized policy. Seven Calendar Days is the Development Default, not mandatory Production duration. Full, restricted or read-only modes may be configured with independent applicability and authorization. Trial Grace requires explicit policy. The effective cutoff is server-authoritative even if the worker is delayed; no indefinite extension. Suspension requires an authorized reason and does not pause, restart or extend term or Grace validity; compensation/extension is a separate accepted amendment. Recheck all current independent causes and applicable original remaining Trial, paid term or Grace validity before restoration. Removing one cause is insufficient if another remains. Automatic restoration only when approved policy and all current conditions permit; no automatic restoration of independent entities, accounts, mappings, roles, delegations, permissions, clearance, module restrictions or add-on entitlement. Grace Renewal creates an eligible new term; expiry is final. A failed, late or missing payment does not independently alter Business Entity or Account state; its Subscription consequences follow the authorized policy.

### 14.7 Invoice and Payment lifecycles (11.10)

Use independently identifiable Commercial Order, Invoice, Payment Attempt, Payment, Payment Allocation, Refund/Reversal/Chargeback, Reconciliation and Financial Ledger records. One common Billing foundation for both families and Add-ons. Preserve compatible multiple Invoice Items, accepted product/price/policy versions, quantities, commercial/financial roles, exact money precision and common rounding. INR and India-only scope; future currency/scope expansion requires approval. Only compatible Seller, Invoice Issuer, currency, billing and tax contexts share an Invoice; different Revenue Models per line are allowed only where grouping is compatible. Seller, issuer, billing party, payer, collector and beneficiary remain distinct. Actual numbering, statutory Invoice/GST and Tax treatment require separate authorized verification.

Invoice State definitions: Draft (unissued); Issued/Open (issued and outstanding without the applicable partial or overdue condition); Partially Paid (eligible partial settlement and outstanding balance); Paid (no outstanding payable); Past Due (positive outstanding after due cutoff, takes precedence over Partially Paid); Void (terminal authorized cancellation of an eligible invoice); Uncollectible (authorized collection classification, recoverable only by approved reopening). Preserve independent amounts and allocations. Use exact matrix in §14.14-B. Initial Draft. Paid can reopen only through authoritative eligible reversal or adjustment; Uncollectible must use its listed reopening transition before Paid. Void is terminal and subject to financial and applicable statutory preconditions. Zero-payable issuance may record issuance and paid events atomically. Issued contractual money cannot be directly edited/deleted; eligible Credit/Debit Note or other authorized linked adjustment preserves history.

Payment State definitions: Initiated (initiation recorded, with separate Payment Attempt identity), Processing (execution underway or final outcome uncertain), Successful (authoritative confirmation), Failed (decisive evidence no success), Reversed/Refunded (full confirmed financial reversal/refund). Initial Initiated; Failed and Reversed/Refunded are terminal. Partial refunds do not change original Successful to a full reversal; record independent gross, reversed and net amounts. Chargeback dispute is not itself a confirmed reversal. Terminal recovery is a distinct linked event. All transitions follow §14.14-B. Invoice, Payment, Subscription and Business/Account lifecycle effects are independent.

### 14.7-A Payment allocation, confirmation and reconciliation (11.10, 11.14)

Use a common Payment Integration Contract independent of a specific gateway, with configurable eligible methods including authorized manual/offline where supported. Every attempt has unique identity. Verify authoritative evidence, merchant/account, order/reference, amount, currency and exact commercial context. Browser redirects, screenshots or API initiation are not proof. Manual payments require current authority and reliable financial evidence; configured human Approval remains independent. Uncertain outcomes stay Initiated/Processing as appropriate; apply §11.13-A, do not infer Failed or Successful and do not blindly retry or duplicate collection. Webhook verification, replay protection, idempotency, authoritative reconciliation and prevention of duplicate effects are mandatory.

Multiple Payments may settle an Invoice; one Payment may allocate to multiple eligible Invoices in the same authorized compatible commercial context. Prevent over-allocation and double allocation; excess/unallocated funds remain independently recorded. Full/partial Refund, Reversal and Chargeback events preserve the original Payment and independent linked identities. Refund approval, execution and confirmation are distinct; dispute outcome needs authoritative evidence. Refund or reversal triggers separate current commercial eligibility review, not automatic entity closure.

Reconcile independently: (1) Invoice vs Payment Allocations, (2) Payments vs authoritative gateway/bank or verified manual evidence, (3) expected vs actual Settlement. Identify missing or duplicate transactions, mismatched amounts, allocations, pending refunds, fees, uncertain outcomes and settlement differences. Resolve discrepancies through authorized linked records, never destructive edits. Fees are separate from confirmed customer payment. Billing reminders and retries are configurable; auto-collection requires valid consent/mandate and cannot retry an uncertain attempt blindly. Activation requires authoritative payment or other explicitly accepted commercial conditions. A zero-price or credit-based arrangement requires its own explicit applicable activation conditions; a zero balance or credit record alone is not proof of eligibility. Late confirmation records actual financial event and posting time, revalidates entitlement independently, and never revives a terminal Subscription. Use eligible new term, credit, refund or authorized resolution where appropriate.

### 14.8 Trial and initial commercial activation (11.07)

Trial is optional and configurable per eligible Plan in both families, with configurable duration and independently accepted Trial Entitlements (full or subset of eligible paid functionality). No universal duration or separate Trial family/engine. Eligibility and history are keyed to the Business Entity and family; normally one Trial per entity/family, with authorized repeat exception under explicit eligibility. Changing User, Owner, Administrator, business name, Plan or Provider does not reset Trial history. No independent Shop or Distribution Unit Trial. Shared Ownership of distinct valid Organizations does not deny independent eligibility. Explicit commercial activation is required, separate from login and account activation. The sole automatic initial selection/activation rule is the authorized first-onboarding Trial below; it is a real commercial operation in the authorized atomic creation transaction, not an inferred entitlement from identity or login. Record start/expiry and use authoritative time. Compatible Trial Add-ons may be eligible; buying a paid Add-on does not itself convert the Base Trial. Authorized extension before expiry only, with policy-defined authority, duration, count and eligibility, reason/audit and preserved original terms; no unlimited automatic extension or revival of expired Trial. Eligible repeat requires a new authorized arrangement.

**Approved initial Trial onboarding (AR-01 revised).** For each new Sub-Portal (Service Provider family) and Organization (Customer family), if no eligible regular Base Plan has been selected and validly established for initial provisioning, automatically select and link the applicable explicitly configured, published, eligible initial Trial offering and activate its real Subscription under the authorized onboarding policy. Main Portal governs the Service Provider offering and direct Customer offering; for indirect Customer onboarding use the eligible current Provider's authorized Customer offering within the accepted model/agreement and Main Portal bounds. A single deterministic initial Trial selection must be configured for the applicable offering/context; missing, ambiguous, expired, incompatible or unqualified terms/route/capacity deny affected provisioning, not fabricate a plan or choose an arbitrary offering. Validate exact initial terms, actual applicable commercial authority/acceptance and applicable approval before commit; approved free Trial terms do not imply payment or charge. The eligible initial Trial must supply at least one applicable User slot and other actual mandatory onboarding entitlements. Establish the entity identity/required relationships, then its selected Subscription (Pending Activation → Trial, or valid separately authorized regular activation if selected), then reserve/consume its actual User Capacity and establish the first mandatory designated account/role/assignment in the same authorized atomic integrity boundary under IAP.R013–R014. No incomplete entity, extra Initial Administrative Allocation, free User exemption, separate Trial family, fabricated payment or overlapping Base Subscription. Rollback the entire internal creation including Trial/usage on confirmed failure; reconcile uncertainty and preserve independent external evidence. Dispatch credentials only after verified commit under Group 12 initial-route contract. Trial starts at successful provisioning effective time, not first login; use the configured finite accepted term, no new duration or indefinite automatic extension. The eligible administrator can view current Trial, limits, expiry and applicable published regular Plan choices after normal login; choose and accept a valid paid conversion using the existing commercial operation. Until selection/conversion the linked Trial record remains, but expiry/suspension restricts effective entitlement under existing policy; no automatic renewal, reset, extension, second Trial or paid charge merely because no Plan was selected. Independently eligible security, recovery and purchase/remediation remain available after expiry. Preserve previous Trial history, conversion, migration, renewal and explicit repeat eligibility; apply no retroactive activation to existing subjects and no automatic Trial for Distributor/Shop or Main Portal. Actual Trial product/terms, not new hard-coded plan values, govern permitted operation readiness.

Support immediate/scheduled Paid Conversion under accepted Product, Price and Policy with authoritative payment/other explicitly accepted conditions. Preserve identity, data, business units, accounts, settings, history and mappings. Check actual capacity and eligible Add-ons and apply §14.5-A. Maintain separate Trial and paid terms with no effective overlap. Expiry never deletes or terminates entity/user data; eligible account, security and commercial purchase operations remain available independently. Activation and all capacity/financial effects must be atomic, idempotent, concurrency-safe and audited.

### 14.9 Renewal, Upgrade, Downgrade, Amendment and Cancellation (11.09, 11.14)

Common commercial change foundation with independent operation identity, accepted old/new terms, effective time, history and lineage. Manual Renewal and optional explicitly accepted Auto-renewal; valid payment authorization required for automatic collection. Advance Renewal does not truncate current term. Each Renewal creates new immutable contractual term and new logical lifecycle instance; at cutover old effective entitlement and any remaining Grace end, with no unauthorized overlap. Apply only the authorized effective termination/expiry cause and approved matrix; cutover alone does not establish a new terminal classification or transition. Renewal price follows applicable accepted policy, including eligible price protection/promotion. Billing anchor and actual activation time in Grace must be explicit; no retrospective authorization. Terminal records never revive.

| Operation | Normal default effective timing |
|---|---|
| Renewal | Next contractual term |
| Upgrade | Immediate |
| Downgrade | Next billing cycle |
| Add-on Increase | Immediate |
| Add-on Reduction | Next Renewal |
| Cancellation | End of current term |

Alternate supported timing requires explicit applicable accepted policy. Compare full entitlement impact, not price alone; assess current capacity before acceptance and revalidate at execution. Review compatibility of all Add-ons, terms, validity, redundancy, quantity and financial impact; compatible arrangements continue on accepted terms, incompatible ones require explicit resolution. No duplicate included feature or charge. Proration is optional under approved eligibility/method using supported calculations, common precision/rounding and visible preview of charges, credits and adjustments. Distinguish refund, credit and adjustment; no unaccepted charge. Scheduled changes do not change current access early; conflicts require explicit resolution. Immediate cancellation only under accepted policy; eligible scheduled cancellation may be withdrawn before effective time. Auto-renewal off is not cancellation. Failed change preserves the prior valid arrangement without automatic extension, deletion or termination. Use independent Order/Scheduled Change lifecycle, §11.13-A uncertain outcome, current approval/authorization and atomic cutover.

### 14.10 Termination, retention and entity independence

Cancellation, expiry or suspension does not automatically deactivate/close a Business Entity, terminate User Accounts, change Ownership, Mapping, structure or Domain History. Preserve data and financial/history records under their independent retention, export and archival rules. No commercial reduction or termination is a deletion instruction.

### 14.10-A Service Provider Migration and Commercial Continuity (11.13)

Eligible Main Portal Direct↔Provider and Provider↔Provider migrations follow existing structural authority and eligibility rules (§6.5 and §16). Preserve Organization, Business Unit, User and data identity, ownership, mapping and structure; no new Organization or cross-Organization data transfer. Contract-preserving continuity is preferred where valid: Existing Contract Continuation, Authorized Contract Amendment, or Replacement Subscription with accepted terms. Migration does not itself cancel, expire, reprice or transfer a valid contract; maintain independent commercial obligations and no effective Base overlap. Future renewal follows applicable accepted agreement. Revalidate target capacity/authority and atomically release source Provider Customer allocation and allocate target Provider capacity where applicable at successful effective cutover; preserve actual Customer Business Unit, User, Desktop, Storage and Trial usage/history. Review each purchased Add-on's compatibility, validity and service responsibility; resolve incompatible Provider-specific services explicitly and apply over-allocation governance.

Do not silently transfer Commercial Accounts, debt, credit, advance payments, commission, wholesale or settlement. Create/select a separately eligible commercial account where needed. Preserve original invoices, payments, agreements, financial ledger, liability and settlement provenance. Old debt remains in original context absent authorized resolution; no universal debt-based migration prohibition, only applicable approved policy. Credits/advances transfer only under explicit valid financial arrangement with linked balanced records or authorized refund/adjustment. No automatic historical revenue transfer; compensation, recovery and reallocation require accepted commercial terms and linked balanced entries. Old Provider current Customer access ends or revalidates under current independent authorization; scoped historical access to its own eligible records remains possible without authority over current business data. New Provider receives no automatic access to old confidential financial records. Pending payments/refunds/settlements/reconciliation remain tied to original context; revalidate affected scheduled renewal, amendment, Add-on and pending approvals. Late external confirmation does not create unauthorized activation. Provider expiry/suspension/closure does not cancel independent Customer subscriptions; Main Portal governs eligible continuity/alternative service arrangements without automatically transferring liabilities. Show impact preview and obtain applicable acceptance; revalidate capacity, current terms, authority and pending effects at explicit effective time. Internal cutover atomic, idempotent, concurrency-safe and audited; failed migration preserves old valid arrangement. External financial uncertainty separately reconciled under §11.13-A.

### 14.11 Financial Ledger, Settlement and Recovery (11.12)

Use a single immutable balanced Double-entry Commercial Financial Ledger, independent of any Customer Business Accounting Module (§6C). Each Journal and Entry has stable identity, source transaction reference, accounting context and currency. Every Posted Journal balances independently (total Debit = total Credit); no artificial balancing across contexts. Main Portal and Provider accounting contexts independent; consolidated reports prevent double counting. Database-driven governed Financial Account Catalogue, eligible Account Mappings and posting templates use one Development-controlled Financial Event/Posting Contract; no arbitrary executable posting scripts. Independently record invoices, payments, allocation, commission, wholesale, fees, tax where approved, credits, refunds, chargebacks, settlements and adjustments. Commercial allocation does not dictate statutory principal-agent treatment or revenue recognition; actual accounting/tax policies require separate verification.

Journal Draft is unposted; Posted is balanced immutable; Discarded is abandoned unposted. Initial Draft; only Draft→Posted/Discarded; both destinations terminal. Draft does not affect posted balance; unbalanced posting prohibited. Corrections require separate linked balanced Reversal/Adjustment Journals, never edit/delete original; reversal does not change original Posted State. Preserve effective event and actual recorded/posted time. Financial Period rules in §14.14-D. Reports from authoritative financial sources, subject to independent scope and data protection.

Settlement Obligation, Settlement Instruction, Payout Attempt, confirmed Payout and Settlement Allocation are distinct. Commission payable and wholesale receivable are independent of actual settlement. Governed manual, periodic, eligible on-demand and partial settlement supported; configure frequency, cutoff, minimum amount, eligible hold/dispute policies, destination, method and recovery/adjustments under accepted agreements. One obligation may have multiple Payouts; one Payout may allocate to multiple compatible obligations in the authorized context. Prevent duplicate/over-allocation. Authoritative evidence required for manual and electronic confirmation. Reserve eligible outstanding amount atomically before disbursement; release only after authoritative outcome permits, not while uncertain. A Failed Payout does not extinguish underlying obligation. Pending/Processing/Successful/Failed/Cancelled follow §14.14-B; direct Pending→Successful only authoritative immediate or verified manual confirmation; cancel only before execution. Later Return/Reversal is separate linked event. Partial/fully/unsettled conditions derive from actual balances, not payout States. Refund Execution follows the same matrix and remains separate from refund approval and financial posting.

After paid Settlement, refunds/chargebacks may create eligible linked recovery under explicit accepted terms (future settlement offset, Provider receivable, actual repayment, authorized write-off). Never arbitrarily debit another party's bank account or rewrite historical payments and settlements. Customer Credit is an eligible Commercial Account balance, not a digital wallet: eligible invoice allocation, authorized refund and adjustment are independent; no wallet recharge, peer-to-peer money transfer or unauthorized cross-account credit transfer. Financial accounting context, authorization, approval, field protection and evidence are mandatory. Initial Development uses simulation/sandbox and authorized manual settlement; actual production tax, chart of accounts, accounting rules, bank payout and split integration require separate verification/approval.

### 14.12 Commercial Revenue Models and Provider Agreements (11.11)

One Development-controlled Commercial Policy Engine, with Database-driven eligible values and versioned agreements, supports four models. Provider's own Subscription charges are distinct from Customer Sales. No separate Plan Family or billing engine.

| Model | Required commercial calculation semantics |
|---|---|
| Commission | Commission = approved rate × eligible net sales after applicable discount, excluding tax. Calculation, payable eligibility and actual settlement separate. Linked eligible refunds/reversals/chargebacks adjust commission without rewriting original. |
| Wholesale 2A | Separate Reference Retail Price and authorized Wholesale Pricing Rule; actual selling price, wholesale price and reference price remain distinct. Provider gross margin is eligible actual selling price less wholesale price. |
| Wholesale 2B | Separate authorized Wholesale Price and authorized markup; actual selling price reflects supported markup/discount rules within approved bounds. Provider gross margin is eligible selling price less wholesale price. |
| Direct | Direct Main Portal sale; no automatic Provider commission or wholesale margin. Existing operational Provider relationship does not automatically change. |

Do not count wholesale margin again as Commission. Discount, refund, adjustment burden and payable timing follow explicit accepted agreement; preserve immutable calculation provenance. Illustrative non-production examples excluding tax and fees: Commission at 20% on ₹1,000 less 10% discount yields ₹180 commission and ₹720 other commercial allocation; 2A retail ₹1,000 and wholesale ₹700 yields ₹300 gross margin before further discount; 2B wholesale ₹1,000 plus 30% yields ₹1,300 selling price and ₹300 gross margin. The examples establish semantics, not mandatory rates or statutory recognition.

Main Portal governs Provider agreements with stable identity and immutable versions, a governed Default Agreement for new Providers, one default Revenue Model and explicitly approved Product-specific exceptions. One effective model per eligible Invoice Line; no retroactive reallocation by publishing new versions. Main Portal sets authoritative boundaries, including eligible minimum/maximum prices, discounts and markup; Provider cannot self-change model or bypass bounds. Resolve Main Portal mandatory governance → eligible Provider Agreement → Product/Price rules → authorized exception/offer → effective accepted terms → immutable snapshot. Missing or conflicting config fails safely; show transparent accepted selling terms. No executable runtime scripts or unauthorized price selection.

Collection is independent from Revenue Model. Explicitly identify Seller, Invoice Issuer, Collector, Merchant of Record, Payer, revenue/settlement beneficiary, fee, tax, refund and chargeback responsibilities. Authorized Main or Provider collection may be supported under separately validated arrangements; customer payment is not proof of settlement. Automated split settlement is optional future capability, not initial requirement. Fees, tax, refunds and settlement terms governed separately. Commercial agreements do not expand Customer-internal authority, scope, clearance or change independent business lifecycle. Non-production Development reference values: Commission 20%, discount ceiling 10%, 2A wholesale 70% of eligible reference retail, 2B wholesale 100% of reference public price with 30% authorized markup. Revised DEV-INR-1 catalogue values and all actual Production prices/rates/agreements remain separately deferred; no activation based on examples.

### 14.13 Integrated Commercial and Security Governance (11.14)

Enforce all applicable current requirements independently across Web, Desktop, Mobile, APIs, jobs, bulk, import/export and alternate paths. Commercial Entitlement is not Permission, Scope, Delegation, Mapping, Clearance or Approval. Existing Groups 01–10, §8.9, §11.13-A and §§11.16–11.23 remain authoritative. Backend-authoritative applicability, current terms, restrictions, domain validation, immutable versions, audit, atomicity, concurrency and idempotency apply to all relevant operations. Do not infer external payment/settlement completion from local commit or client confirmation. Financial evidence, balanced posting and duplicate protection remain mandatory regardless of configured Human Approval. Preserve 40 integrated acceptance scenarios and independent 90% Backend/Frontend coverage/security/E2E obligations; conceptual approval, documentary verification, code conformity, runtime and Production readiness are separate. Physical schema and storage measurement implementation, revised DEV-INR-1 values, production Trial/Grace, pricing, agreements, tax/statutory/recognition policies, payment gateways, collector/Merchant of Record, settlement cycles and payout integrations remain independently deferred. No current regulatory or runtime compliance is inferred from conceptual approval.

### 14.14-A Commercial lifecycle inventory

The following eleven independent lifecycles contain 52 state definitions and 88 non-self transitions: Commercial Catalogue 4/6; Catalogue Version 3/2; Subscription 7/21; Purchased Add-on 5/9; Commercial Order/Scheduled Change 6/6; Invoice 7/22; Payment 5/6; Financial Journal 3/2; Payout Attempt 5/6; Refund Execution 5/6; Financial Period 2/2. The effective balances, Unsettled/Partially Settled/Fully Settled, Over-allocation, Outstanding Balance, Partially Refunded, Remaining Credit and Uncertain Outcome are derived conditions, not additional states. Every lifecycle is subject to §8.9's 16-point Lifecycle Documentation Standard, with specific semantics in §§14.2-A.1, 14.3-A, 14.6–14.12 and 14.14-B–D. Do not infer additional states or transitions from implementation.

### 14.14-B Complete Group 11 Lifecycle Transition Matrices

Every destination not listed below is prohibited; the same-state case is not a transition. Every operation remains subject to current authority, commercial context, independent authorization, data protection, configured approval where applicable, domain validation, effective time, atomicity and concurrency.

**Commercial Catalogue — Draft, Active, Inactive, Archived; initial Draft; Archived terminal**

| Current | Allowed destinations |
|---|---|
| Draft | Active, Archived |
| Active | Inactive, Archived |
| Inactive | Active, Archived |
| Archived | None |

**Catalogue Version — Draft, Published, Discarded; initial Draft; Published/Discarded terminal**

| Current | Allowed destinations |
|---|---|
| Draft | Published, Discarded |
| Published | None |
| Discarded | None |

**Subscription — Pending Activation, Trial, Active, Grace Period, Suspended, Cancelled, Expired; initial Pending Activation; Cancelled/Expired terminal**

| Current | Allowed destinations |
|---|---|
| Pending Activation | Trial, Active, Cancelled, Expired |
| Trial | Active, Grace Period, Suspended, Cancelled, Expired |
| Active | Grace Period, Suspended, Cancelled, Expired |
| Grace Period | Suspended, Cancelled, Expired |
| Suspended | Trial, Active, Grace Period, Cancelled, Expired |
| Cancelled | None |
| Expired | None |

**Purchased Add-on — Pending Activation, Active, Suspended, Cancelled, Expired; initial Pending Activation; Cancelled/Expired terminal**

| Current | Allowed destinations |
|---|---|
| Pending Activation | Active, Cancelled, Expired |
| Active | Suspended, Cancelled, Expired |
| Suspended | Active, Cancelled, Expired |
| Cancelled | None |
| Expired | None |

**Commercial Order / Scheduled Change — Draft, Pending, Completed, Cancelled, Expired, Failed; initial Draft; Completed/Cancelled/Expired/Failed terminal**

| Current | Allowed destinations |
|---|---|
| Draft | Pending, Cancelled |
| Pending | Completed, Cancelled, Expired, Failed |
| Completed | None |
| Cancelled | None |
| Expired | None |
| Failed | None |

**Invoice — Draft, Issued / Open, Partially Paid, Paid, Past Due, Void, Uncollectible; initial Draft; Void terminal**

| Current | Allowed destinations |
|---|---|
| Draft | Issued / Open, Void |
| Issued / Open | Partially Paid, Paid, Past Due, Void, Uncollectible |
| Partially Paid | Issued / Open, Paid, Past Due, Uncollectible |
| Paid | Issued / Open, Partially Paid, Past Due |
| Past Due | Issued / Open, Partially Paid, Paid, Void, Uncollectible |
| Void | None |
| Uncollectible | Issued / Open, Partially Paid, Past Due |

**Payment — Initiated, Processing, Successful, Failed, Reversed / Refunded; initial Initiated; Failed/Reversed / Refunded terminal**

| Current | Allowed destinations |
|---|---|
| Initiated | Processing, Successful, Failed |
| Processing | Successful, Failed |
| Successful | Reversed / Refunded |
| Failed | None |
| Reversed / Refunded | None |

**Financial Journal — Draft, Posted, Discarded; initial Draft; Posted/Discarded terminal**

| Current | Allowed destinations |
|---|---|
| Draft | Posted, Discarded |
| Posted | None |
| Discarded | None |

**Payout Attempt — Pending, Processing, Successful, Failed, Cancelled; initial Pending; Successful/Failed/Cancelled terminal**

| Current | Allowed destinations |
|---|---|
| Pending | Processing, Successful, Failed, Cancelled |
| Processing | Successful, Failed |
| Successful | None |
| Failed | None |
| Cancelled | None |

**Refund Execution — Pending, Processing, Successful, Failed, Cancelled; initial Pending; Successful/Failed/Cancelled terminal**

| Current | Allowed destinations |
|---|---|
| Pending | Processing, Successful, Failed, Cancelled |
| Processing | Successful, Failed |
| Successful | None |
| Failed | None |
| Cancelled | None |

**Financial Period — Open, Closed.** Every newly created Financial Period has initial State **Open**. Open permits eligible authorized Financial Posting subject to Accounting Context, period boundaries, effective time and independent validation. Closed prohibits ordinary Financial Journal Posting while authorized historical access/reporting remain subject to independent requirements. Closure requires current authority and Financial Validation; reopening requires current authority, explicit reason, audit and configured Approval. Neither state independently grants financial authority.

| Current State | Open | Closed |
|---|---|---|
| Open | Same state — not a transition | Allowed, subject to Closure requirements |
| Closed | Allowed, subject to Reopening requirements | Same state — not a transition |

Exactly two non-self transitions remain approved: Open → Closed and Closed → Open. Neither state is terminal. Posted Journals remain immutable; late events use authorized reopening or an approved Late-posting Policy, with actual event time distinct from recorded/posted time and linked balanced Adjustment/Reversal Journals for corrections. Financial Period State never automatically changes Subscription, Add-on, Invoice, Payment, Account, Business Entity, Module, Permission, Scope or Clearance state.

These matrices contain exactly 52 States and 88 permitted non-self transitions. Posted Journals remain immutable; reversal does not change the original Posted state. Partial Refund, Over-allocation, balances, settlement conditions, Remaining Credit and Uncertain Outcome remain derived conditions, not lifecycle states.

### 14.14-C Lifecycle operation matrices

The following allowlists describe applicable operations on the record in the named State. All permitted operations are conditional upon current actor authority, exact context, independent authorization, data clearance, applicable configured approval, authoritative domain validation, current effective time and concurrency. An operation on a separate new record or independent commercial/security management operation is not an operation reviving a terminal record. Unlisted transitions are prohibited; no new record-level operations may be inferred from omission. Ordinary runtime hard deletion of historical lifecycle records is prohibited. The following explicitly include the approved Catalogue, Subscription and Financial Period operation matrices. Catalogue and Subscription operations must also respect the independent record/version and contract eligibility requirements. The exact physical operation design and any not-yet-approved operation-specific role or automatic cause must not be invented.

| Lifecycle | State | Allowed or conditional operations on the record |
|---|---|---|
| Commercial Catalogue | Draft | Governed view; edit unpublished definition; create version; publish/activate; archive; copy to independent identity |
| Commercial Catalogue | Active | Governed view/history; create version; eligible new purchase; deactivate; archive; independent copy |
| Commercial Catalogue | Inactive | Governed view/history; create version; reactivate after current validation; archive; independent copy; no new purchase |
| Commercial Catalogue | Archived | Governed view/history; independent copy only; no reactivation/new purchase |
| Catalogue Version | Draft | Governed view; edit unpublished version; publish; discard |
| Catalogue Version | Published | Governed view/history; eligible use if parent/current commercial criteria pass; no edit/discard |
| Catalogue Version | Discarded | Governed historical view; no publication/revival |
| Subscription | Pending Activation | Governed view; initial activation to Trial/Active; cancel; expire under approved cause; no operational entitlement |
| Subscription | Trial | Governed view; eligible trial extension; Paid Conversion; entitlement usage and Add-on purchase under policy; suspend; cancel; expire; eligible Grace entry |
| Subscription | Active | Governed view; eligible entitlement usage; renewal/amendment; Add-on purchase; suspend; cancel; expire; eligible Grace entry |
| Subscription | Grace Period | Governed view; policy-controlled entitlement usage, new-term renewal, amendment and Add-on purchase; suspend; cancel; expire |
| Subscription | Suspended | Governed view; eligible restoration; policy-controlled entitlement usage, renewal/amendment/Add-on; cancel; expire |
| Subscription | Cancelled/Expired | Governed historical view; no revival or entitlement usage; separately eligible new term purchase under independent rules |
| Purchased Add-on | Pending Activation | Governed view; activate under terms; cancel; expire |
| Purchased Add-on | Active | Governed view; effective use where compatible/valid; eligible quantity change/renewal; suspend; cancel; expire |
| Purchased Add-on | Suspended | Governed view; restore if eligible; cancel; expire; no entitlement inferred while suspended |
| Purchased Add-on | Cancelled/Expired | Governed historical view; no revival/effective entitlement; separately eligible new purchase |
| Commercial Order / Scheduled Change | Draft | Governed view; prepare; submit; cancel |
| Commercial Order / Scheduled Change | Pending | Governed view; evaluate prerequisites; complete only after authoritative execution; cancel before completion under terms; expire; fail on authoritative outcome |
| Commercial Order / Scheduled Change | Completed/Cancelled/Expired/Failed | Governed historical view; no terminal rewrite/revival |
| Invoice | Draft | Governed view; prepare/edit unissued terms; issue/open; void under approved preconditions |
| Invoice | Issued/Open | Governed view; eligible payment allocation; partial/paid/past due; void/uncollectible under approved conditions; linked adjustment |
| Invoice | Partially Paid | Governed view; eligible payment allocation; open/paid/past due/uncollectible via approved financial conditions; linked adjustment |
| Invoice | Paid | Governed view; linked correction or authoritative reversal may reopen to Open/Partially Paid/Past Due under matrix; no direct Void |
| Invoice | Past Due | Governed view; eligible payment allocation; open/partial/paid/void/uncollectible under approved conditions; linked adjustment |
| Invoice | Void | Governed historical view; terminal |
| Invoice | Uncollectible | Governed view; authorized reopening to Open/Partially Paid/Past Due; no direct Paid |
| Payment | Initiated | Governed view; process; authoritative immediate success/failure |
| Payment | Processing | Governed view; reconcile; authoritative success/failure; no blind retry |
| Payment | Successful | Governed view; eligible allocation; independent partial/full refund/reversal; full reversal/refund state only upon confirmation |
| Payment | Failed/Reversed/Refunded | Governed historical view; no revival; separately linked eligible recovery/attempt |
| Financial Journal | Draft | Governed view; prepare/validate/balance; post or discard |
| Financial Journal | Posted | Governed view; linked new reversal/adjustment only; no edit/delete |
| Financial Journal | Discarded | Governed historical view; no posting/revival |
| Payout Attempt | Pending | Governed view; process; authoritative immediate/verified manual success; decisive failure; cancel before execution |
| Payout Attempt | Processing | Governed view; reconcile; confirmed success or decisive failure; no blind retry or cancellation |
| Payout Attempt | Successful/Failed/Cancelled | Governed historical view; no revival; separate linked Return/Reversal or eligible new attempt under obligation controls |
| Refund Execution | Pending | Governed view; process; authoritative immediate/verified manual success; decisive failure; cancel before execution |
| Refund Execution | Processing | Governed view; reconcile; confirmed success or decisive failure; no blind retry or cancellation |
| Refund Execution | Successful/Failed/Cancelled | Governed historical view; no revival; separate linked financial event or eligible new attempt |
| Financial Period | Open | Governed view/reporting; eligible Journal Posting; eligible Adjustment Posting; close with current authority and financial validation; no Posted Journal edit/delete |
| Financial Period | Closed | Governed view/reporting; authorized reopen with current authority, reason, audit and applicable Approval; no ordinary Journal/Adjustment Posting; no Posted Journal edit/delete |

### 14.14-D Lifecycle-specific preconditions, causes and effects

Apply §8.9, the precise transition sets in §14.14-B and the independent controls in §14.13. All lifecycle mutations record actor/system cause, reason, effective time, prior/new State, applicable identity/version, provenance and audit; preserve immutable history. For every transition, validate the actual allowed source/target, exact applicable business conditions, current authorization or explicitly supported system cause, validity and pending dependencies. Commit related internal mutations and history atomically with idempotency, concurrency controls and invalid-transition rejection. For uncertain external execution use §11.13-A; do not infer success/failure, re-execute blindly or use terminal revival. No new automatic cause, actor or universal Approval requirement is implied.

#### 14.14-D.1 Commercial Catalogue and Catalogue Version

Definitions, initial conditions and terminality: §14.2-A.1. Authorized Catalogue management may activate a valid Draft, archive eligible Draft/Active/Inactive after required impact assessment/confirmation, deactivate Active, or reactivate Inactive when current applicable definitions, price periods and authority pass. No automatic archival/reactivation is inferred. Inactive blocks new sale, not existing accepted contracts. Pending purchase/change revalidates applicable current authority and frozen conditions. Authorized Version management may publish only a valid unpublished Draft or discard an unaccepted Draft; publication/discard are final, without parent State change or retroactive contractual edit. New Draft version has independent identity. Preserve publication provenance and accepted versions; no reactivation of published/discarded version is needed or permitted. Distinguish historical use from new-sale eligibility.

#### 14.14-D.2 Subscription and Purchased Add-on

Definitions and activation: §§14.6–14.8. Pending Subscription activates to Trial only under eligible explicit Trial activation (including the approved automatic initial onboarding selection and authorized activation under §14.8) or to Active only under accepted activation conditions; cancel under authorized terms or expire at applicable cutoff. Trial converts to Active under accepted paid conditions; Trial/Active enter Grace only under applicable explicit grace policy; Trial/Active/Grace may suspend under authorized cause, cancel under accepted conditions or expire at applicable final validity. Suspended may restore to Trial/Active/Grace only if the original applicable window remains valid and every current cause/requirement clears; cancellation/expiry follow accepted terms and authoritative time. Authorized actors and approved system time/policy causes must not infer activation or restoration from mere payment confirmation. New term Renewal and replacement follow §14.9. Terminal records cannot revive. Pending operations revalidate actual terms, cutoff and authority; invalid pending changes cannot silently execute. No independent entity or account mutation.

Purchased Add-on definitions: Pending Activation (not effective), Active (valid purchased entitlement subject to applicability), Suspended (restricted without extending validity), Cancelled and Expired (terminal). Pending→Active requires compatible accepted Add-on and applicable base/independent-service eligibility and activation conditions; Pending/Active/Suspended→Cancelled requires authorized effective cancellation; expiry at own applicable final validity; Active→Suspended under authorized restriction; Suspended→Active only within original validity and current eligibility. Any automatic effect is limited to expressly supported policy/time causes. Pending purchase/change revalidates current compatibility, capacity, validity and authority; base restrictions may affect effective entitlement without rewriting stored Add-on State. Maintain original purchased terms and history; no revival, unauthorized overlap or automatic data removal.

#### 14.14-D.3 Commercial Order and Scheduled Change

Draft is proposed, not submitted; Pending awaits applicable acceptance, payment, approval, conditions or effective time; Completed means authoritative commercial mutation completed; Cancelled means authorized pre-completion cancellation; Expired means applicable cutoff ended; Failed means decisive evidence the expected mutation did not complete. Initial Draft; last four terminal. Draft→Pending on authorized submission of valid terms; Draft/Pending→Cancelled only under authorized pre-completion cancellation; Pending→Completed only after actual eligible operation executes; Pending→Expired at applicable cutoff subject to uncertain-outcome reconciliation; Pending→Failed only when authoritative evidence establishes no successful mutation. Payment/Approval are separate and not automatic completion. Authorized commercial actors and supported execution/time causes must revalidate current terms, capacity and authority; no arbitrary conflict resolution. Preserve proposal, accepted/frozen terms, schedule, idempotency, execution and event history. Failure preserves prior valid contract. No terminal revival; recovery or replacement uses separate eligible record.

#### 14.14-D.4 Invoice and Payment

Definitions, independent records and allocation: §§14.7–14.7-A. Invoice issuance requires validated compatible accepted contractual items; Draft may Void only under approved financial/statutory conditions. Issued/Open or Partially Paid/Past Due transitions derive from authoritative outstanding and allocation/adjustment facts: Paid when no outstanding; Partially Paid when eligible partial allocation and not overdue; Past Due when positive outstanding after due cutoff; Open when reopened with outstanding and applicable Open condition. Paid may change only under confirmed reversal/adjustment through listed destinations. Past Due may return to Open/Partially Paid only when authoritative due/financial conditions support it. Uncollectible requires authorized collection classification; reopen only under authorized recovery to listed destinations, never directly Paid. Void is terminal and requires approved preconditions; no direct Paid→Void. Zero-payable issue/paid history atomic. Authorized financial actors and authoritative payment/allocation/time causes only; do not infer external money from client state. Issued original terms immutable; preserve credit/debit/reversal history. Pending allocations/refunds reconcile and revalidate exact context; no double effects.

Payment Initiated→Processing when execution starts; Initiated/Processing→Successful only with authoritative verified evidence, or →Failed only with decisive failure; Successful→Reversed/Refunded only on confirmed full reversal/refund. Partial events preserve Successful State and linked net amounts. Authorized method/actor or verified external outcome drives transition, not browser confirmation. Uncertain stays unresolved in Initiated/Processing, with no blind retry. Failure/reversal terminal; separate linked recovery/attempt where eligible. Preserve Payment Attempt identity, authoritative confirmation, allocation, refund and reconciliation history. Late confirmation does not automatically activate a Subscription. All money allocation and posting effects idempotent, concurrency-safe, context-bound.

#### 14.14-D.5 Journal, Payout Attempt and Refund Execution

Journal initial Draft; Posted and Discarded terminal. Draft→Posted only balanced, authorized, context/currency-valid, source-linked and eligible-period posting; Draft→Discarded only authorized abandonment before posting. Actor or supported authoritative financial event uses common posting contract, not arbitrary manual edits. Draft has no balance effect; original Posted remains Posted after separate reversal. Pending postings revalidate period, source and idempotency; no restoration of terminal Journal. Preserve actual event/posting times and journal history.

Payout and Refund Execution each start Pending; Processing indicates initiated/uncertain execution; Successful means verified disbursement/refund; Failed means decisive failure; Cancelled means authorized pre-execution cancellation. Last three terminal. Pending→Processing only when eligible authorized instruction and reservation/validation permits actual execution; Pending→Successful requires authoritative immediate or verified manual confirmation; Pending/Processing→Failed only decisive evidence; Processing→Successful only confirmed result; Pending→Cancelled only before execution under authority. No Processing cancellation or blind retry. Refund approval is independent from execution/posting. Confirmed financial records are linked to original obligations and events; prior obligations are not extinguished by failure. Pending reservations and allocations remain governed by authoritative outcome, no duplicate payout/refund. Later return/reversal or recovery is a separate linked financial event, not terminal revival. Preserve instructions, attempts, confirmation, allocation and audit; no automatic external result assumption.

#### 14.14-D.6 Financial Period (11.14-A)

Exactly Open and Closed; every newly created Financial Period starts Open. Open permits only eligible authorized posting for applicable Accounting Context, period boundaries and effective time; it is not authority for other periods or contexts. Closed prohibits ordinary Journal/Adjustment Posting; authorized historical view and reports are independent. Open→Closed requires current authorized authority and applicable financial validation. Closed→Open requires current independent authority, reason, audit and applicable configured Approval. No automatic opening/closure cause beyond approved behavior is inferred. Neither State is terminal. Reopening never permits editing/deleting Posted Journals. Late events and corrections use authorized reopening or an applicable approved Late-posting Policy; preserve actual event time, actual recorded/posted time and eligible posting context. Pending postings revalidate current period and financial authority before commit; closure/posting races require atomic concurrency control. Period State does not automatically change any commercial, account, entity, module, permission, scope or clearance lifecycle. Preserve period and posting history, reason, actor, time and audit. Use the complete operation matrix in §14.14-C.


## 15. User Account Lifecycle and Initial Credential Establishment

### 15.1 Account boundary in the Customer Business Architecture

Each Customer Business User Account belongs to exactly one Organization's Business Architecture. A User Account cannot be reused across multiple Organizations.

The same natural person may work in two or more Organizations, but each Organization must provision a separate User Account for that person. Each account has a separate User Code, mandatory Email address, credentials, account state and history; any registered Mobile Number is optional under §15.11.3 and must not be reused across that person’s Organization-specific accounts. The Email address must likewise not be reused.

A User Account created within Organization A cannot be used to access Organization B, even where the same person works in both Organizations or holds ownership rights in both. This restriction does not prevent a User from being explicitly assigned to multiple eligible Distributors/Shops within the single Organization's own Business Architecture under the separately governed User Scope and Permissions rules.

### 15.2 User Account states

The Customer Business User Account states are:

| State | Meaning |
|---|---|
| Pending Verification | Required account/contact or initial credential verification has not been completed. |
| Active | Account is established and may authenticate, subject to applicable authentication, association, scope, and permission controls. |
| Locked | Account authentication is temporarily blocked by security controls, such as repeated failed attempts or risk detection. |
| Suspended | Account use is restricted by an authorized administrative or security action. |
| Deactivated | Account is disabled for normal use but remains identifiable and historically preserved. |
| Terminated | The account relationship has been formally ended; normal authentication is permanently prohibited. |

Invited is not a User Account state and is not part of the CBMS account model. CBMS does not use invitation URLs or invitation links.

Password Change Required is a restricted credential-establishment condition, not a separate User Account state. An account in this condition must not receive normal business access.

### 15.3 Three independent User-related lifecycles

The following three lifecycles are separate and must not be conflated:

1. **User Account Lifecycle:** creation, verification, activation, locking, suspension, deactivation, and termination of the account record.
2. **User–Business Association Lifecycle:** establishment, activation, suspension, and revocation of the association within that account's permitted Customer Business Architecture.
3. **Authentication Credential / Authenticator Lifecycle:** creation, verification, use, replacement, expiry, compromise handling, and revocation of passwords, OTP methods, and other approved authenticators.

A transition in one lifecycle affects another only through an explicitly defined rule. In particular, terminating one Organization-specific User Account does not terminate a different account held by the same natural person in another Organization.

### 15.4 Authorized User provisioning; no invitation model

No public registration or self-registration is supported for any Sub-Portal, Organization, Distributor, Shop or User Account, on any canonical/custom host, client, public URL, API or alternate entry. Except for the sole expressly authorized protected Main Portal installation under Group 04 INS, creation requires an authenticated, currently authorized existing User within the exact registered operation, jurisdiction, Permission, Scope, eligibility and applicable approval. Apply §15.13 IAP.R011–R014 for complete independent provisioning: Main Portal may create all eligible entity types; eligible Sub-Portal actors may fully provision Organizations in their own authorized provider jurisdiction; eligible Organization actors may fully provision their own direct Distributor/Shop children. Main Portal exclusively provisions Sub-Portals and their first Provider accounts; Ownership Registry writes remain Main Portal-only and separate from ordinary provisioning. Subsequent account creation follows the existing exact context-specific authority; no public creation or retained Customer-internal authority from Provider onboarding. The system creates the exact account record and immutable User Code, applies the effective context-specific credential policy and preserves the three exclusive account contexts.

CBMS does not send an invitation URL, activation URL, registration link, or any other link to complete account provisioning. Restricted credential setup, verification, login, MFA and recovery for an already provisioned exact account use existing approved proof contracts; they cannot create an account, entity, designation, role or grant. Existing independently authorized pre-login support/continuity purposes are not registration or provisioning. See §15.15 for Sub-Portal initialization after Main Portal provisioning and §15.16 for Organization initialization through the authorized direct Main Portal or independent eligible Sub-Portal provisioning path.

### 15.5 Organization-configurable initial credential method

Each Organization must be able to configure one of these initial credential-establishment modes:

| Configuration mode | Required process |
|---|---|
| Email Temporary Password | CBMS sends the generated Temporary Password to the User's registered email. The User establishes a permanent password through the restricted bootstrap process. |
| OTP Password Setup | CBMS sends an OTP using a supported verified channel. The User enters the OTP inside CBMS and establishes a permanent password. |
| Both Required | The User must successfully complete both the Email Temporary Password proof and the OTP Password Setup proof before normal account use is enabled. |

The three modes are selectable Organization configuration values. Both Required means both proof methods are mandatory; it does not mean the Organization may select either one at runtime.

Supported OTP delivery channels are Email, SMS to the registered mobile number, and WhatsApp to the registered mobile number. The selected channel must be available and verified for the account. OTP delivery and Temporary Password delivery must not include any URL or link.

The Organization's configured mode governs the account establishment process. A later change to the Organization's configuration does not silently reset credentials or force existing Users through a new setup process. A future re-verification or credential replacement must be a separately authorized action.

### 15.6 Temporary Password bootstrap behaviour

The Email Temporary Password is a single-purpose bootstrap credential. It is not a general password and cannot be used to access normal business functions.

The Temporary Password may authenticate the User only into the restricted initial password-establishment process. If password validation or password storage fails, it must remain valid for retry within that same restricted purpose until it is successfully replaced, expires, or is explicitly revoked. A failed password-change attempt alone must not invalidate it.

Until the permanent password has been successfully stored, all normal business operations, dashboards, modules, data access, and account functions other than the required password-establishment process remain blocked.

After successful permanent-password storage, the Temporary Password is immediately and permanently invalidated. It cannot be used again. It must have a defined expiry and revocation capability and must be protected as a secret.

### 15.7 OTP password setup and retry behaviour

OTP is a one-time, short-lived verification secret bound to a specific account and password-establishment purpose. It must be cryptographically generated, rate-limited, protected from replay, invalidated after successful verification, and excluded from application logs and long-term plaintext storage.

Successful OTP verification establishes only a restricted password-setup session. That session permits password creation and confirmation only. It does not grant normal CBMS account access.

If password storage fails after successful OTP verification, the User may retry within the still-valid restricted setup session without reusing the consumed OTP. If the restricted session expires or is revoked before the permanent password is stored, a new OTP verification is required. The same restrictions apply when the Organization selects Both Required; normal account use remains blocked until both required proofs and permanent-password establishment succeed.

OTP is an approved supported method, but it is not treated as compromise-proof. The Organization may select OTP alone, Temporary Password alone, or both methods as mandatory.

### 15.8 Password storage and credential security

Permanent and Temporary Password values must never be stored as plaintext in the CBMS database or written to logs. Password storage must use an appropriate adaptive password-hashing algorithm and properly managed salts. Temporary Passwords must be transmitted only through the configured email channel and protected as bootstrap secrets.

Credential changes, resets, authenticator replacement, recovery, compromise handling, and revocation must be authenticated or verified through their applicable approved processes. Any successful password change or security-sensitive credential change must apply the relevant session renewal/revocation controls defined by the Login and Authentication Architecture.

### 15.9 Account recovery without URLs

Password recovery and account recovery must not use URL tokens, reset links, magic links, or any other URL-based action.

Normal self-service recovery uses the approved OTP/authentication mechanisms and must not disclose unrelated accounts or permit abuse. Final Administrative and Hierarchical Recovery authority is defined in §15.12.5: the protected Main Portal Owner is VPS/console-only; designated Provider and Customer Administrative Accounts are recoverable by authorized Main Portal Users exclusively; regular Provider and Customer Users may be recovered by authorized Main Portal Users or eligible same-context Administrators within applicable Permission and Scope. No Service Provider-to-Customer administrative recovery, cross-context local recovery, administrative self-recovery, or authority inferred from legal Ownership, designation, hierarchy, or Service Provider status is permitted. Eligible independent self-service recovery follows §15.12.4. Administrative recovery uses explicit effective Permission, valid Scope, exact target/context validation, secure reauthentication/MFA, applicable configured approval, and a reason. Designated administrative-account terminology never establishes legal Ownership eligibility or recovery authority.

Main Portal Owner recovery is exclusively through an internal command executed from the authorized VPS console. No web, REST, desktop/mobile recovery route, special recovery user, emergency code or reusable installation bootstrap is permitted for that account. The command recovers the existing Owner only; it supports password, MFA, administrative authority and compromised/suspended-account restoration as needed, changes only the selected affected state, requires explicit confirmation and uses the authoritative credential, authorization and lifecycle services. It must preserve identity and historical records, revoke affected sessions/tokens and avoid logging or exposing secrets. Preserve a viable administrative/recovery path without requiring a compromised account to remain active.

The method of verifying the real person's identity during authorized support recovery is the responsible business's internal matter. The application must not impose or track an identity-verification method, documents, workflow, verification status or attestation. Every administrative recovery attempt/outcome must be retained in the existing Audit Trail with actor (or console execution source), target, business, recovery type, non-secret before/after state, timestamp, result and session invalidation where applicable. Never log passwords, temporary credentials, OTPs, MFA secrets or tokens. No recovery sends a URL or link.

### 15.10 Termination and historical integrity

When a User Account is Terminated:

- Normal authentication is permanently denied.
- Active sessions and account-bound authentication tokens are revoked.
- Active authenticators/credentials are revoked or rendered unusable.
- The account's active associations are ended according to the account termination process.
- The User Code is retained as a historical identifier and is never reassigned.
- Existing business records and Audit Trail events retain their original actor/account reference.
- Termination of this account does not terminate another separate account belonging to the same natural person in another Organization.
- Terminating a User Account does not deactivate, suspend, close, or alter the Business Entity.

The final login, session, client, and credential requirements are governed by §15.11. User Scope and Permissions remain governed by Sections 7–9; authentication does not grant authorization.

### 15.11 Final Group 04 authentication, credential, OTP, MFA, client, and session baseline

The following Group 04 requirements are final and govern all applicable supported contexts and clients. They preserve the shared User Master and separate Account Binding Architecture in §3.15.8; authentication never creates or expands authorization, scope, ownership, or business access.

#### 15.11.1 Central OTP Security Policy

CBMS has one Central OTP Security Mechanism for every applicable delivered OTP purpose, including Initial Password Setup and applicable verification or recovery purposes. Every OTP is bound to the exact User Account and purpose, is exactly six numeric digits, is cryptographically generated, single-use, securely verified, replay-protected, and excluded from logs. Main Portal controls the policy. Default validity is five minutes; the minimum resend interval is 60 seconds; no more than three resends are permitted after initial issuance; and no more than five incorrect verification attempts are permitted per issued OTP. Resend and verification-attempt counters are independent. Five incorrect attempts invalidate that OTP. A replacement OTP is allowed only within the remaining resend allowance and applicable security rules; issuing one invalidates the previous OTP. The final permitted resend remains usable within its validity and attempt limits. When the resend allowance is exhausted and another OTP is required, the applicable process is blocked for one hour. New requests, setup replacement, and channel switching must not bypass counters or blocking. TOTP-based MFA is separate and is not subject to delivered-OTP resend rules.

#### 15.11.2 Configurable Password Security Policy

CBMS uses a hierarchical configurable Password Security Policy with entity-specific and setting-specific override governance. The absolute minimum password length is eight characters for ordinary accounts; effective minimum length may be configured upward. The sole protected Main Portal Super Administrator has a separately locked effective minimum of at least 15 characters from initial establishment through every subsequent password change and recovery; stronger compatible policy may apply. No ordinary account default is changed by this protected-owner rule. Maximum length is configurable with an approved default of 128 characters, and all supported clients must process at least 64 characters end-to-end without silent truncation. Spaces and Unicode are not permitted. Uppercase, lowercase, numeric, and special-character requirements are independently configurable; defaults do not mandate composition, and a disabled category is not prohibited. Password-manager autofill and paste remain supported. MFA is recommended for passwords shorter than 15 characters, but password length alone does not create a mandatory MFA rule.

Breached-password and common-password checking is mandatory. HIBP Pwned Passwords is the approved primary breached-password mechanism, with a trusted, verified, sufficiently fresh local dataset fallback. If neither trusted mechanism is available, password creation, change, and reset fail closed; normal authentication using an existing valid credential is not blocked by provider unavailability. Password history is configurable from five through ten, default five. Secure adaptive hashing, no plaintext storage, and no password logging are mandatory. Routine periodic password expiration is disabled; compromise-driven replacement remains mandatory. No security control may be disabled through configuration, override, or Subscription.

The effective policy applies to the User Account. Multiple valid policies enforce their stricter compatible requirements; impossible or conflicting configurations are rejected. Policy changes use existing credential-update mechanisms. A noncompliant existing password requires a restricted secure password-update process before normal business access, without unnecessary bulk resets or suspensions and without recovering plaintext properties from hashes.

#### 15.11.3 Login identification and identifiers

Every new primary authentication request uses `User Code + Enabled Identifier + Password`. The User Code must be manually entered on first login and is required for every new primary authentication. A Browser or Application Client may remember the User Code only with explicit User consent; the remembered value must be removable and changeable, must not authenticate the User, create trusted-device status, or add authority, and is never a substitute for authentication. The User Code identifies the exact User Account, and the enabled secondary identifier must belong to that account. Email remains mandatory; Mobile Number and Username are optional, with Email Login enabled and Username/Mobile Login disabled by default. Identifiers remain account-bound, independently configurable, normalized and verified as applicable. Email comparison is case-insensitive; Mobile Number uses India-only ten-digit canonical input; registration alone is not proof of mobile control. Username is optional, three to 60 ASCII characters using letters, digits, period, underscore, or hyphen, compared case-insensitively, and governed by the Main Portal Reserved Username Registry. New Email and Mobile identifiers must complete the applicable verification before use as verified login or recovery identifiers; registration alone is not proof. Identifier changes require secure authenticated procedures. Every account retains at least one usable enabled identifier. Identifier changes do not alter User ID, User Code, Ownership, or business authority and must preserve history and audit.

Authentication validates the exact Account Context, account state, credentials, applicable client/device requirements, credential-establishment requirements, and MFA requirements before normal business access. Missing, invalid, ambiguous, suspended, terminated, or conflicting contexts fail closed. Restricted setup and enrollment sessions never grant general business access. Authentication and Authorization remain separate and use the shared Central Authentication Architecture.

#### 15.11.4 Initial credential establishment

The three approved modes remain Email Temporary Password, OTP Password Setup, and Both Required. The approved starting platform default for ordinary account setup is OTP Password Setup using Email, inherited only along the existing authorized setting applicability paths; a valid explicit applicable policy may select another supported mode/channel. Missing, invalid, ambiguous or unqualified effective policy must fail closed, never trigger a weaker fallback. The protected first-installation mode must be explicitly selected and validated before live secret issuance under Group 04 §11; the ordinary default does not silently select the Owner mode. Mandatory email verification remains separate unless the registered proof contract expressly covers both purposes. A Temporary Password is generated only by CBMS, delivered only by Email for initial setup, valid by default for 15 minutes with validity configurable within approved governance, restricted to setup, never stored or logged in plaintext, and never grants normal access. OTP setup uses the Central OTP Security Mechanism and approved Email, SMS, or WhatsApp channels. Both Required requires both proofs; using the same delivery channel for both is discouraged but not prohibited and does not create two independent MFA factors.

Setup uses one restricted, time-limited session with configurable validity. Successful OTP verification consumes the OTP; password-policy failures may be retried within the valid session without OTP reuse. Successful password establishment atomically invalidates related temporary credentials and setup sessions. Setup replacement and configuration changes must not bypass Central OTP counters, blocking, mandatory security controls, or account-context boundaries. Account-provisioning, activation, verification, and password-setup URLs/links remain prohibited. Ordinary setup configuration changes are prospective, except required security revocation; prospective behavior must not bypass currently mandatory Password Policy or Stable Core security requirements.

**Initial credential validity governance (Owner-approved 12 December 2026).** Main Portal governs two independent positive integer minute settings for initial credential establishment: Temporary Password validity (minimum 5, default 15, maximum 15 minutes) and restricted Setup Session validity (minimum 5, default 15, maximum 15 minutes). The values are resolved through the canonical effective security policy; subordinate overrides require exact approved applicability, explicit eligibility and existing locked-bound and authorization governance. These limits do not redefine administrative recovery validity. Bind the resolved values, issuance times, deadlines and policy provenance to the exact setup flow. A Temporary Password can be verified only before its own expiry and while its restricted Setup Session is valid; previously verified proof remains evidence only within that same valid, unrevoked flow, without reusing the expired credential. The setup deadline also bounds OTP proof use and permanent-password establishment; the independent Central OTP expiry and counters remain binding. A setup session cannot confer normal access. Ordinary configuration changes are prospective, except required security revocation; no configuration change may revive expired/revoked credentials or sessions, extend an issued deadline, reset OTP counters or bypass current mandatory password or Stable Core rules. Protected first installation retains explicit mode selection, protected authority, applicable qualified inputs and the separately locked Owner safeguards; never infer protected installation policy from an ordinary-account default.

#### 15.11.5 MFA governance

MFA uses standard TOTP. Optional MFA and Mandatory MFA are supported; Optional remains the ordinary-account default. Mandatory TOTP is a locked requirement for the sole protected Main Portal Super Administrator from initial enrollment through every normal authentication and applicable recovery; no policy or self-service action can downgrade that account to Optional or bypass required proof. Users may voluntarily enable MFA. Mandatory MFA may apply to all Users or selected Users, Roles, Scopes, and designated administrative accounts under existing applicability, authorization, and common override governance. Mandatory MFA takes precedence when valid policies overlap; Main Portal-locked security controls cannot be weakened. MFA belongs to the User Account, not legal Ownership.

Mandatory enrollment creates only a restricted enrollment session; normal access requires enrollment and challenge completion. Voluntary MFA is challenged on every new authentication. Enrollment requires the applicable password proof and verification of the new authenticator. Replacement requires password, existing MFA verification, and replacement verification except through separately authorized recovery. Optional disablement requires password and existing MFA verification; Mandatory MFA cannot be self-disabled. Delivered OTP cannot bypass TOTP MFA. TOTP uses six-digit codes and a standard 30-second time-step. The default is five challenge attempts within a 60-second rate-limit window; rate-limit settings remain under controlled Main Portal security governance. Replay prevention, encrypted secrets, no secret redisclosure/logging, session invalidation, history, and audit are mandatory. Changing Mandatory to Optional does not automatically remove an enrolled authenticator; newly mandated MFA revalidates existing sessions. Authenticator-loss recovery is governed by §15.12.6: authorized Administrative Recovery is required, self-service OTP/password reset is insufficient, and restricted re-enrollment must complete before normal access.

**TOTP challenge rate-limit governance (Owner-approved 12 December 2026).** Main Portal alone may govern the integer failed-challenge attempt limit (minimum 3, default 5, maximum 5) and integer rate-limit window (minimum 60, default 60, maximum 300 seconds). These are global security controls applicable to each exact User Account, with no subordinate override. Six digits and the 30-second time-step remain locked. Use the existing account-wide challenge counter and window across all sessions, clients and devices. The window begins with the first failed challenge; a genuine successful non-replayed challenge or expiry of the applicable window permits the normal reset, subject to existing independent security/recovery restrictions. Each evaluated failed challenge counts once; exhausted attempts deny further challenge evaluation until the applicable window permits it. Serialize verification, counter updates, replay protection and policy application so concurrent attempts cannot exceed the limit. Configuration changes, a new login, client/device changes or retry must not themselves reset counters or create an earlier admission through a previously exhausted window; preserve existing active restrictions and apply applicable stricter policy. Recovery and authenticator lifecycle remain governed by existing approved contracts. Verify compatibility with existing account-lockout and Administrative Recovery protections; this decision does not introduce a separate account-lockout lifecycle, threshold or recovery bypass. Missing, invalid or unqualified policy denies the affected challenge and dependent operations, not unrelated eligible operations.

#### 15.11.6 Application clients and device management

Web Portal, Desktop App, and Mobile App use the Central Backend API and shared authentication and authorization. A client is not a Business Entity, Account Context, or business-data source. Device Activation and User Authentication are separate, and activation grants no Permission or Scope.

The Web Portal has no mandatory separate device activation. Desktop Activation is Tenant-bound, uses a CBMS-generated securely stored expiring, single-use activation code with configurable validity, validates tenant binding and applicable entitlement, counts capacity only after successful atomic activation, and permits multiple authorized Users to authenticate independently on one activated Desktop. Missing capacity entitlement never grants unlimited capacity. Desktop capacity is determined by Subscription/Entitlement rather than a hardcoded numeric limit; capacity reduction and downgrade treatment follow §§14.5-A and 14.9; existing successful-activation semantics remain independent. User logout or termination does not automatically revoke an independent Tenant Desktop Activation.

Mobile Activation belongs to the User Account and permits at most one active Mobile instance per User. Replacement atomically revokes the previous instance; failed replacement preserves it. Device listing, activation, replacement, and revocation require applicable authentication, Permission, and Scope. User-bound lifecycle changes affect corresponding user-bound devices without unnecessarily affecting other Users or independent Tenant Desktop Activations. Activation credentials, history, and audit are protected.

#### 15.11.7 Sessions and tokens

One Central Session and Token Management Architecture applies to all eligible User Accounts and Web, Desktop and Mobile clients, including Organization, Distributor and Shop-associated users. Device Activation, User Session, Authentication Token and restricted-purpose proof/session are independent. The exact User Account, Account Context, applicable client/device and Web host/mapping generation bind every session. Own-session management is core, not a paid benefit or an ordinary assignable business role. Administrators require explicit operation authority and complete affected scope; provider relationships, ownership, designation and partial Business Unit association do not confer authority. Protected Main Portal Owner manages own sessions; ordinary administrators cannot revoke them; authorized VPS console emergency revocation is separate from recovery.

Normal session lifecycle: Active to Logged Out, Revoked or Expired only; terminal states irreversible. Defaults: idle 30 minutes, absolute 12 hours, access token 15 minutes where applicable, expiry warning five minutes, Web three / Desktop two / Mobile one simultaneous normal sessions per account, overall six; compatible stricter eligible policies apply. Remote termination requires applicable fresh proof within five minutes. Persistent Remember Me disabled by default; no bypass of approved authentication or absolute limits. Explicit user-selected termination at a session limit after complete required proof; no arbitrary eviction. Background polling, token refresh and automatic activity never extend inactivity; full new authentication establishes a new session. Web uses secure host-only cookies and CSRF protection; native clients use qualified protected token storage and rotation; refresh reuse revokes affected family and session. Server-side effective revocation is enforced on subsequent access independently of token expiry. Account, credential, authenticator, device, host, entitlement and migration effects follow exact applicable boundaries; Role/Permission/Scope changes are enforced at subsequent authorization decisions without unrelated blanket logout; Ownership changes do not automatically affect sessions.

The authoritative detailed defaults, lifecycle, operation/authority matrix, exact Session Record-binding Family, bulk operation, restricted admission, security history, White Label, notification and acceptance rules are in [Group 04 — Central Session and Token Management](../Groups-01-14/04-Authentication-and-Security.md#8-decision-0408--central-session-and-token-management-0408-a). Apply the independent Group 05 account/recovery, Group 08 restriction, Group 12 communication, Group 13 preservation and DWL contracts. OWASP ASVS 5.0 Level 2 is the application verification minimum, with applicable additional Level 3 controls selected by risk and feasibility; stronger CBMS requirements prevail.

#### 15.11.8 Unified credential setup persistence

The approved logical architecture is Unified Credential Setup Persistence with one Central Credential Establishment Service across normal Main Portal, Sub-Portal Provider, and Organization Customer contexts, while preserving separate mutually exclusive Account Bindings. Every setup process binds to one exact User Account and valid context; proofs, credentials, and sessions cannot cross contexts. At most one Initial Credential Setup process may be active per User Account. Authorized replacement revokes the prior setup and related credentials/sessions without bypassing Central OTP counters or blocking. Temporary Password, OTP, and Both Required remain supported; completion is atomic; temporary credentials and restricted sessions are invalidated; only necessary non-secret history and audit are retained.

Establish the physical setup persistence from the approved logical model in the authorized greenfield implementation. Exact columns, constraints, physical schema, migration strategy, retention schedules, and protected Main Portal Owner recovery persistence must conform to the applicable approved integrity, security and data-governance contracts.

#### 15.11.9 Protected first installation

One-time console-only first installation establishes exactly one Main Portal installation, valid independent ownership, protected Owner account, exclusive binding/designation and explicitly approved initial authority. Apply [Group 04 §11 — Protected First Installation](../Groups-01-14/04-Authentication-and-Security.md#11-decision-0410--protected-first-installation). Only explicitly authorized installation operator and exact target; installation control Uninitialized/Preparing/Installed, Installed terminal. Independently bound 256-bit-or-stronger one-time deployment secret, maximum/default 15 minutes, five incorrect attempts then revocation and one-hour installation-target block. Existing initial credential, mandatory email verification, password and applicable MFA proofs remain binding; no public wizard, ordinary business access or reusable bootstrap. Bounded pre-installation configuration and protected-purpose delivery are restricted to the exact installation, with Group 12 qualification. Commit all required identity, binding, credential, authority, configuration, audit and secret consumption atomically; reconcile uncertain outcomes before any further attempt. Permanent closure survives restart/restore; ordinary owner recovery is separately console-only and cannot reinstall.

### 15.12 Final Group 05 administrative account, lifecycle, and recovery baseline

#### 15.12.1 Administrative account contexts and cardinality

Main Portal has exactly one protected installation-bound Administrative Account, preserving the existing protected identity, lifecycle, and VPS/console-only recovery architecture. Each Sub-Portal has exactly one Designated Provider Administrative Account in the valid Sub-Portal Provider Account Context. Each Organization has exactly one Designated Customer Administrative Account in the valid Organization Customer Account Context. Provider and Customer designations are independent. Distributor and Shop have no independent designation category or Account Context; their administration uses Organization accounts, associations, Permissions, and Scope.

A designation refers to an existing eligible User Account and is not a new User Account Type. Legal Ownership is not an eligibility condition; the designated holder need not be a legal Owner, and a legal Owner need not have a User Account. Designation does not automatically grant Roles, Permissions, Authority Scope, Credentials, or recovery authority. Multiple ordinary Administrators remain supported under applicable authorization and entitlement rules. A designation concerns only its own Sub-Portal or Organization and never grants authority over another entity or its internal operations.

Initial designation and regular replacement are distinct operations. Initial designation where no current designation exists follows the complete authorized provisioning jurisdiction in IAP.R011; regular replacement is one-for-one, atomic, concurrency-safe, and must not leave a required designation empty. Regular replacement requires an eligible Active successor with applicable authentication requirements completed, secure actor reauthentication, applicable MFA verification, applicable Permission and Authority Scope, exact current-designation and successor Account Context validation, and configured approval where applicable. A failed replacement leaves the existing valid designation intact. Replacement does not automatically change the previous account's independent Roles, Permissions, Credentials, or Account State, and one entity's designation change does not alter another entity's designation or authority. Service Provider migration does not automatically change a Customer designation or designation authority. Designation and replacement history and audit are mandatory. A compromised designated account may be suspended while preserving an authorized recovery path.

#### 15.12.2 Designation jurisdiction

Main Portal retains central designation and replacement authority for every Sub-Portal and Organization. Execution requires an authorized Main Portal User with applicable Permission and Authority Scope; Main Portal authority is not unrestricted access for every Main Portal User. Initial designation also follows the expressly authorized creator jurisdiction in IAP.R011; the Main Portal's central designation and replacement authority remains unchanged. The protected Main Portal Owner rules remain separate.

The current Designated Provider Administrative Account may replace its own Sub-Portal designation, and the current Designated Customer Administrative Account may replace its own Organization designation. This special local authority is restricted to the corresponding entity, cannot be obtained merely through an ordinary Role or Permission, and cannot be delegated to another ordinary User or entity. Applicable configured approval remains separate and mandatory where configured; no universally mandatory approval floor is created.

A Sub-Portal may establish the first Customer designation only in its own authorized initial Organization provisioning operation under IAP.R011. It cannot subsequently designate or replace an existing Customer administrator or exercise Customer-internal authority merely because it is the Service Provider. A Service Provider Relationship alone does not establish designation authority. An Organization cannot designate or replace another Organization's or Sub-Portal's Administrative Account. One Sub-Portal cannot designate another Sub-Portal's account. Legal Ownership does not establish designation authority. These are Stable Core boundaries and cannot be created through configuration or override.

#### 15.12.3 Account lifecycle and administrative recovery

The only User Account states are Pending Verification, Active, Locked, Suspended, Deactivated, and Terminated. The permitted transitions are: Pending Verification to Active or Terminated; Active to Locked, Suspended, Deactivated, or Terminated; Locked to Active, Suspended, Deactivated, or Terminated; Suspended to Active, Deactivated, or Terminated; Deactivated to Active or Terminated; and Terminated to none. Password Change Required, MFA Enrollment Required, OTP blocking, and session expiry are restricted security conditions, not additional Account States. Pending Verification becomes Active only after required credential establishment and verification.

Lifecycle uses one central mechanism across independent Main Portal, Provider, and Customer Account Contexts with exact context validation, applicable Permission and Authority Scope, configured approval where applicable, required reason, backend enforcement, atomic integrity, and audit. Suspension and Deactivation prevent normal authentication, invalidate related sessions/tokens, revoke applicable User-bound activations, preserve associations while preventing unauthorized access, preserve identity/history, and preserve independent Tenant Desktop Activations. Termination is final and irreversible, revokes active credentials/authenticators, sessions/tokens and User-bound activations, ends corresponding User–Business Associations, preserves User ID, User Code, historical records and audit, and never permits User Code reuse. A returning individual requires a new eligible User Account. Recovery does not automatically restore Active; restoration is a separate authorized lifecycle operation. Account lifecycle does not automatically alter Ownership, Business Entity Lifecycle, Service Provider Relationship, other independent accounts, or independent Roles and Permissions.

#### 15.12.4 Self-service recovery

Self-service Password Recovery applies only to eligible normal User Accounts. It requires User Code, an enabled same-account identifier, exact Account Context resolution, registered and appropriately verified recovery channels, Central OTP controls, account-enumeration protection, rate limiting, blocking, and a restricted recovery session. A newly supplied Email or Mobile Number cannot become a recovery destination through the recovery request. Pending Verification uses Initial Credential Establishment; Active is eligible; Locked may recover while remaining Locked; Suspended, Deactivated, and Terminated are prohibited. Protected Main Portal Owner self-service recovery is prohibited.

Where MFA exists, existing authenticator verification is required; delivered OTP cannot replace or bypass TOTP. Recovery applies the effective Password Policy, grants no normal business access, consumes proofs and recovery sessions, invalidates old sessions/tokens and User-bound device access, requires normal authentication afterward, and preserves account state, MFA binding, designation, Roles, Permissions, Ownership, identity, audit, history, and independent Tenant Desktop Activations. Necessary security notifications are emitted without credentials, secrets, unrelated identity disclosure, or links. Default recovery configuration is enabled Self-service Password Recovery and enabled Email OTP Recovery; SMS and WhatsApp OTP Recovery are disabled by default. Restricted Recovery Session validity is configurable under Main Portal governance. Common entity/setting override governance applies without weakening Stable Core or Central OTP controls.

#### 15.12.5 Administrative and hierarchical recovery

One Central Administrative Recovery Mechanism serves independent Account Contexts. Authorized jurisdictions are: Protected Main Portal Owner — VPS/console only; Main Portal Regular User — authorized Main Portal User; Designated Provider Administrative Account — authorized Main Portal User exclusively; Regular Provider User — authorized Main Portal User or eligible Administrator of the same Sub-Portal; Designated Customer Administrative Account — authorized Main Portal User exclusively; Regular Customer User — authorized Main Portal User or eligible Administrator of the same Organization; Distributor/Shop User — authorized Main Portal User or eligible Organization Administrator within applicable Scope.

Administrative recovery requires applicable Permission and Authority Scope, exact target/context/state validation, secure actor reauthentication and applicable MFA, target verification through the approved procedure, configured approval where applicable, and a reason. No Service Provider-to-Customer recovery, cross-context local recovery, administrative self-recovery, or recovery authority derived solely from Ownership, designation, hierarchy, or Service Provider status is permitted. Administrative recovery does not confer designation or ordinary business authority.

Administrative password recovery uses an expiring CBMS-generated Temporary Password or approved OTP recovery process. The Temporary Password is displayed once to the authorized Administrator for secure delivery to the intended User, only for the restricted recovery process; it does not change the Email-only Initial Credential Establishment rule. Administrators never view or choose another User's Permanent Password. Pending Verification is handled through Initial Credential Establishment; Active, Locked, Suspended, and Deactivated are eligible with state preserved; Terminated is prohibited. Recovery invalidates old credentials, sessions, tokens, proofs, and User-bound device access, preserves independent Tenant Desktop Activations, emits required secret-free security notifications, and records secret-free history/audit.

#### 15.12.6 Authenticator-loss recovery

Normal authenticator replacement preserves §15.11.5: password, existing MFA verification, and replacement verification. When the existing authenticator is unavailable, authorized Administrative Recovery under §15.12.5 is required. Password, Email OTP, SMS OTP, or WhatsApp OTP alone or together cannot create a self-service authenticator reset. Service Providers cannot recover Customer authenticators; Designated Provider and Customer Accounts require authorized Main Portal intervention; the protected Main Portal Owner remains VPS/console-only.

Recovery validates actor, target, Account Context, eligibility, authentication, MFA, and configured approval; permanently invalidates the old authenticator; requires restricted enrollment and verification of a new authenticator by the intended User; and never exposes or retains the new authenticator secret to the Administrator. Normal access remains blocked until required enrollment succeeds. Optional and Mandatory MFA remain applicable, mandatory MFA remains mandatory, and previously enrolled Optional MFA is re-enrolled rather than silently removed. No Backup Recovery Codes, Emergency Credentials, or recovery bypasses are introduced. Combined Password and Authenticator recovery satisfies both purposes independently before normal access.

#### 15.12.7 Administrative lockout protection

Every applicable Sub-Portal and Organization designation must be preserved or atomically replaced; a required designation cannot be removed without a valid replacement, and a designated account cannot be terminated before authorized replacement. Compromised designated accounts may be suspended while preserving an independent authorized recovery path. Lockout protection evaluates the effective administrative/recovery outcome of relevant account, designation, Role, Permission, Scope, and authentication-policy changes and is concurrency-safe. It does not require a compromised account to remain Active. Lockout protection itself never grants Roles, Permissions, Authority Scope, designation authority, or recovery authority; it cannot bypass Central Authorization, Direct Deny, or configured approval, and it cannot create or duplicate the protected Super Administrator established solely under §15.13, an emergency User, or a reusable emergency credential. The protected Main Portal Owner remains installation-bound, non-replaceable through ordinary paths, console-recoverable only, and subject to identity/history/session/token/audit preservation.

#### 15.12.8 Recovery persistence architecture

The final logical architecture is Shared Security Foundation with Independent Process Governance. Decision 04.09 Unified Credential Setup Persistence remains approved for initial setup. Initial Credential Establishment and Recovery remain independent purposes and lifecycles, using one Central Recovery Service and Unified Logical Recovery Persistence for normal Main Portal, Provider, and Customer contexts. Every recovery process binds to the exact User Account, Account Context, and purpose; Provider–Customer separation remains strict; recovery persistence grants no authority. Shared mechanisms include Central OTP, effective Password Policy, authenticator security, restricted sessions, session/token revocation, and audit.

At most one active Credential Recovery Process may exist per User Account. Combined Recovery is supported only when both purposes are independently satisfied. Replacement invalidates previous recovery credentials/sessions and cannot bypass OTP limits, blocking, approval, or other security controls. Completion, replacement, and invalidation are atomic and concurrency-safe. Recovery history and audit retain necessary non-secret evidence without retaining obsolete temporary credential verifiers or unnecessary secrets indefinitely. Protected Main Portal Owner persistence remains installation-bound and console-only without requiring a separate physical recovery table. Exact tables, columns, constraints, migrations, concurrency primitives, and purge mechanisms remain implementation details; apply the current [Group 13 retention and disposal contract](../Groups-01-14/13-Data-Retention-Archival-Historical-Records-and-Data-Disposal-Governance.md), including protected security-material cleanup and independently required non-secret evidence.

### 15.13 Initial Administrative Authority, Default Administrative Roles and Business Entity Provisioning Governance (approved)

The Project Owner explicitly approved the five-level initial administrative model, including the protected Main Portal Super Administrator, with the current independent provisioning and Ownership separation rules below. This section is the sole normative source for the approved provisioning and special authority semantics. Read §§4, 7–11, 13–15, Groups 02–11 and the other applicable contracts together with this section. Where an ordinary-user authorization or assignment rule would contradict the expressly defined protected Owner exception, this section governs that exact account only. The current independent provisioning rule applies to all otherwise eligible ordinary operations: no invented mandatory inter-entity participation, approval or waiting stage, while expressly governed relationship decisions, exceptional recovery, statutory obligations and existing applicable approvals remain intact. Preserve all other approved controls, including the single central evaluator, separate account contexts, ownership independence, commercial rules, lifecycle and protected security invariants.

#### Initial account and role profiles

| Entity | Required initial administrative account / holder | Role created and assigned during authorized provisioning | Role owner | Initial scope and grant boundary |
|---|---|---|---|---|
| Main Portal | Exactly one protected installation-bound Main Portal Owner, new exclusive Main Portal account | Super Administrator, protected special role | Main Portal | Full ecosystem, all current/future registered Permissions, supreme Grant and configuration authority under IAP.R001–R006 |
| Sub-Portal | One new Designated Provider Administrative Account, exclusive Provider binding | Service Provider Administrator | Exact Sub-Portal | Full explicitly authorized Provider jurisdiction; only eligible permissions and grant/management capability |
| Organization | One new Designated Customer Administrative Account, exclusive Customer binding | Organization Administrator | Exact Organization | Explicit full own Organization and eligible current/future structural Distributor and Shop scope; eligible grant/management authority |
| Distributor | Eligible existing or new Organization User, including authorized parent Administrator | Distributor Administrator | Exact Distributor | Exact unit, explicit association and scope; local management only as expressly authorized by Organization |
| Shop | Eligible existing or new Organization User, including authorized parent Administrator | Shop Administrator | Exact Shop | Exact unit, explicit association and scope; local management only as expressly authorized by Organization; no structural children |

#### Binding rules

**IAP.R001.** Exactly one protected Super Administrator identity is created with the installation-bound Owner account. Its protected role and assignment are established automatically as an explicit part of the authorized atomic first-installation operation, not through a generic grant-all role or a reusable bootstrap. Identify authority from the trusted immutable protected installation/account and protected role assignment, never role name, legal Ownership, caller flag, session claim alone or Main Portal context alone.

**IAP.R002.** The protected Super Administrator is the supreme authority for every supported registered operation throughout the ecosystem, including all current and future eligible entities and current and future registered Permissions, grant and configuration management, ownership, accounts, roles, templates, commercial administration, communications, support, data and audit access. No ordinary positive grant, ordinary User Assigned Authority Scope, delegated authority, tenant/provider association grant, assignability restriction, Direct Deny or Deny Exception, subordinate policy, or separate Sensitive Clearance grant may limit or be a prerequisite to this protected authority. The central evaluator resolves this explicit authority source against exact trusted target, operation and context; never impersonate a target User or merge account bindings. Registered target applicability and actual supported behavior remain necessary. All other Main Portal users retain the ordinary authorization model.

**IAP.R003.** The protected Owner needs no other User's approval for its own authorized operations, including authority changes and otherwise configured approval paths. Execute through the existing authoritative operation with an audited protected-Owner authority decision; do not manufacture a review vote, impersonate a reviewer, approve an unrelated request or rewrite an existing approval history. For an existing request, preserve the approved request lifecycle and its recorded decisions; no automatic execution of an uncertain or stale request. Ordinary actors remain subject to configured approval and reviewer independence.

**IAP.R004.** The protected role/assignment cannot be deleted, archived, deactivated, reassigned, copied as supreme authority, delegated as supreme status, revoked or narrowed; no second Super Administrator, alternate identity, bootstrap reuse or ordinary replacement. Normal management, bulk and alternate paths cannot weaken it. Other Roles and ordinary grants may be created and assigned only through existing eligible management operations; they never carry supreme status. Preserve ordinary Owner recovery and emergency console session revocation rules.

**IAP.R005.** Supreme authority is not exemption from authentication, applicable MFA/fresh proof, valid account/session/client/host admission, exact registered operation and target validation, legal and commercial transaction integrity, independent entity/record lifecycles, system safety controls or audit. The global Permission Inactive emergency freeze remains an operation-level Stable Core safety cutoff, not removal of the protected Owner's Permission authority; the Owner may perform the separately registered authorized unfreeze operation, never execute an invalid/frozen operation by bypass. No secret disclosure, plaintext credential retrieval, URL-bearing human communication, false outcome, destructive history rewrite, unqualified integration, invalid entitlement or fabricated payment. The Owner can administer eligible entitlements, restrictions and configuration through their authorized operations; it does not manufacture a valid business result. Sensitive Data access covers all applicable authorized classifications, but non-disclosable security material remains protected.

**IAP.R006.** Register and enforce the protected authority source in the single central evaluator and all actual entry paths. New registered Permissions and eligible targets become available to the protected Owner without ordinary grant copying or scope refresh; a catalogue entry alone never creates executable behavior. Verify current identity and current registration on every operation; no stale token/cache, caller-controlled target or alternate evaluator. Protect the sole root and audit every exercise and attempted mutation of its authority.

**IAP.R007.** Use exactly four initial administrative Global Default Template profiles for Sub-Portal, Organization, Distributor and Shop, with eligible development-registered Permission selections and current version/provenance. They use the existing Group 06 mechanism; no independent role-master or template engine. The authorized provisioning operation explicitly selects the applicable eligible template/version and creates the independent entity-owned initial Role, assigns the exact eligible account, and establishes separate association, scope and grant/management authority. Ordinary template preference or registration creates no Role, account or grant. A template cannot copy authority or bypass eligibility; protect the root role from template derivation.

**IAP.R008.** Sub-Portal initial Administrator can administer its own Provider identity, eligible users, roles, assignments, scope, templates, configuration, provider support and communication, and authorized customer onboarding/commercial operations within actual Provider jurisdiction. Explicit scope and grant authority must cover the eligible initial administrative functions. No peer/upstream authority, Customer internal administration or designation/recovery authority through Provider status alone, Ownership writes or global catalogue administration. The expressly registered initial Customer provisioning operation includes first designation and initial Role/assignment under IAP.R011–R014; it grants no continuing Customer authority. Future Provider targets require the applicable expressly authorized scope rule; no implicit relationship-derived expansion.

**IAP.R009.** Organization initial Administrator can administer its own Organization, users, roles, eligible grants/scope, local templates, configuration and approval policies; initiate/manage eligible Distributor and Shop provisioning and administration under §§5, 7, 9, 13 and Group 11. The initial scope expressly includes eligible existing and future direct structural Distributor/Shop children under the approved full-scope assignment rule, not another Organization or a mapped counterparty. Preserve explicit eligibility and current authority; no provider or upstream administration, Ownership writes, entitlement bypass or Stable Core changes. This future-child inclusion does not apply automatically to other users.

**IAP.R010.** Each Distributor and Shop receives its own initial administrative Role assigned to an eligible Organization account, with exact unit association and scope. The authorized parent Organization Administrator may hold that Role or choose another eligible existing/new User. The same Organization account may hold separate eligible assignments for multiple units; no extra account context, compulsory separate account per unit, independent designated-account category or independent subscription. Local User/Role/Permission/Scope management only when explicitly authorized by the parent and effective grant authority; otherwise the parent administers. Mapping does not authorize counterpart administration. Shop is terminal; Distributor and Shop cannot create structural children.

**IAP.R011.** Complete independent creation jurisdiction: authorized Main Portal actors may fully provision eligible Sub-Portals, Organizations (direct or under an eligible Provider relationship), Distributors and Shops; the protected Super Administrator retains all existing central authority under IAP.R001–R006. Only Main Portal creates Sub-Portals and their first designated Provider accounts. Eligible authenticated Sub-Portal actors may fully provision Organizations within their own authorized Provider jurisdiction, including the first exact Customer account, designation, eligible initial Organization-owned Role, assignment, association, scope and grant/management authority. Eligible authenticated Organization actors may fully provision their own direct Distributor and Shop children under IAP.R010. Distributor and Shop cannot create structural children. No separately required Main Portal action, approval, identity, account impersonation, participation or inter-entity coordination to complete an otherwise authorized creation; existing applicable independently configured approvals still apply. The initial provisioning grant is operation-specific, exact-target and limited to new entity creation; it does not confer subsequent Customer-internal administration, designation replacement, recovery, Ownership writes, global catalogue authority or cross-tenant access. Ordinary replacement and recovery remain under §15.12. Designation remains independent of legal Ownership, account state, Role, Permission and Scope.

**IAP.R012.** Every initial ordinary Role must contain the eligible registered administrative capabilities needed for its approved jurisdiction, including create/manage eligible users, roles and assignment where that entity is authorized, scope and configuration as applicable. Define the exact Resource/Action/Permission and grant/management binding in the existing catalogue and applicable delivery package before serving; no invented permissions, blanket grant-all ordinary role, unregistered operations, grant beyond the expressly authorized initial-provisioning profile/jurisdiction or ordinary governing actor and business scope. The narrowly registered creation operation may establish the approved initial target-owned grants without requiring the creator to personally hold Customer-internal Permissions or scope; no grant to the creator, arbitrary role or permission selection, or subsequent grant authority follows. Current applicable Active/Assignable, classification, approval and data restrictions remain binding for ordinary actors/holders. New permissions or template updates do not expand existing ordinary roles; refresh explicitly under Group 06. Later role changes and designated replacement remain independent and must preserve administrative continuity.

**IAP.R013.** Before committing initial administrative records validate exact entity type/identity, existing exact structural Parent or authorized Provider relationship as applicable, commercial/account/unit capacity, credential setup mode and eligible template/version, account/binding, designation where mandatory, role/assignment, association, scope, grant authority, configuration, authenticated creator and applicable approval. Preserve exact Account Context, provider/customer separation, uniqueness and independent Legal/Professional Identity requirements. Ownership Registry is not part of ordinary entity/account creation or readiness: no Owner Master/Link writes within ordinary provisioning, no mandatory recorded Owner Set, no Main Portal coordination, and no creation, activation, login or business-operation restriction due to absent registry information. Authorized Main Portal records ownership independently under §5.3 and Group 02. The separately approved protected first installation follows INS.

**IAP.R014.** Commit required identity, relationship, applicable account/binding/designation, Role, assignment, association, scope, grant authority, capacity allocation where applicable, required configuration and audit atomically for the authorized creation. Use existing domain-owner operations and central evaluator; the registered complete provisioning operation establishes explicitly authorized initial grants before normal access, under the authenticated creator's exact provisioning jurisdiction, not an unrestricted system actor or substituted Main Portal actor. Validate creator authority and applicable versions before commit; rollback on failure, ensure idempotency and concurrency-safe unique creation, preserve actual external effects separately. First installation follows INS; ordinary provisioned accounts remain Pending Verification until required proof, password and applicable MFA completed. No external delivery is falsely claimed atomic with database commit; failure does not admit the account. No new lifecycle state. For first Sub-Portal/Organization creation apply the required §14.8 initial Subscription ordering before first User allocation; apply Group 12 §8.1 initial credential routing and §14.5-A allocation. Entity and account activation and commercial activation remain independently governed; do not expose normal operations before all applicable creation, verification, entitlement and administrative readiness gates pass.

**IAP.R015.** Administrative readiness requires an effective administrative path, not just stored role/account labels. Verify initial role, valid association, scope, grants, credential eligibility and ability to perform necessary registered administration after activation. For Distributor/Shop verify eligible local holder or authorized parent administration. Apply §15.12.7 lockout protection to relevant account, designation, role, permission, scope and security changes; preserve independent recovery path and reject accidental loss of required administrative capability. Compromised accounts may be restricted without keeping them Active; no automatic permission restoration, substitute emergency account or designation-derived authority. Super Administrator remains protected and console-recoverable under existing security rules.

**IAP.R016.** Preserve audit and history for provisioning, authority decisions, profile/version, account and exact role/scope/assignment, capacity and provisioning outcomes; audit separate registry operations independently; redact secrets. Use existing Resource/Action/Permission registration, operation inventories, data governance and protected error contracts. No additional lifecycle, module, account tier, authorization engine, approval engine or source-specific implementation is authorized by this decision.

#### Operation and acceptance matrix

| Check | Operation / case | Required acceptance |
|---|---|---|
| IAP.S001 | First installation | Atomic singleton protected account, role, assignment and supreme authority; failure at each write leaves no partial live owner; no ordinary bootstrap reuse |
| IAP.S002 | Root use across five levels | Eligible registered operation against exact current/future target succeeds without ordinary grants, scope, Deny, clearance or configured human approval; ordinary account with identical role label fails |
| IAP.S003 | Root mutation/copy/delegation | Ordinary, bulk, alternate and concurrent writers cannot duplicate, remove, reassign, narrow or copy supreme authority; separate ordinary grants remain bounded |
| IAP.S004 | Root safety and approval | Reject invalid session, secret disclosure, invalid target, frozen operation, unqualified action, invalid business lifecycle or financial effect; allow registered unfreeze; no fake review vote or stale/uncertain execution |
| IAP.S005 | Sub-Portal provisioning | New exact Provider account/designation, Role and independent scope/grants; after proof eligible provider administration; reject peer and continuing Customer internal designation/authority; permit only the exact initial Customer provisioning authority under IAP.R011 |
| IAP.S006 | Organization provisioning | Main Portal or eligible Sub-Portal independently completes new exact Customer account/designation, Role and explicit current/future child scope without Main Portal action for Sub-Portal creation; after proof eligible own administration; reject foreign context, continuing Provider-derived grants and implicit expansion for other users |
| IAP.S007 | Distributor provisioning | Authorized Main Portal or parent independently creates unit without additional Main Portal action or ownership prerequisite; own Role, eligible existing or new Organization User and exact scope/association; parent admin option; reject foreign account, local unauthorized grants and mapping-derived rights |
| IAP.S008 | Shop provisioning | Same independent complete creation without additional Main Portal action or ownership prerequisite and account/role integrity; reject new structural child, foreign context and unapproved local management |
| IAP.S009 | Independent Ownership Registry | Missing Owner Set permits otherwise eligible ordinary creation, activation, login and operations; Main Portal-only separate valid registry writes; subordinate cannot write Owner Master/Links; failed registry update does not undo or block valid provisioning; protected INS remains separate |
| IAP.S010 | Template/profile/permission eligibility | Correct entity/version and eligible grant set; reject archived/incompatible or unregistered permission, stale version, excessive grant; no automatic ordinary template refresh or supreme role derivation |
| IAP.S011 | Capacity and credential gates | Existing account reuse does not create new account capacity; new accounts/units use applicable capacity, failure rolls back allocation; pending/unverified holder cannot obtain normal admission |
| IAP.S012 | Designation replacement and lockout | Exact existing replacement rules, eligible successor, independent authority and recovery path; reject removal/termination without required replacement; permit compromised-account restriction with independent recovery |
| IAP.S013 | Concurrency and audit | Duplicate provisioning, last-capacity race, stale template/authority, credential failure and retries preserve exact committed identities and evidence; no partial serving or secret leakage |
| IAP.S014 | Future capability and acceptance | New registered Permission/eligible target available to protected Owner; ordinary role requires explicit grant; verify actual central evaluator, owner services, all applicable entry paths and delivery evidence |

Apply these rules and cases to Roadmap 01B, 01C, 02A–D, 03A–E, 04A–D, 05B–C, 07A–E, 08A–C and applicable subsequent delivery packages, with final cumulative verification at GF-11. Actual implementation/test identifiers, qualified catalogue profiles and evidence remain delivery work; no execution authorization follows.

### 15.14 Main Portal Initialization and Operational Configuration Governance (approved)

The Project Owner approved this targeted Main Portal initialization and operational configuration decision on 8 December 2026. Apply §15.13 IAP, §15.11 and Group 04 §11 INS, §6B, §10 and each owning domain together. This section governs the composition, initialization boundary, initial-record policy and readiness allocation; it is not a second source of domain values. The approved display/business starting values are in §6B, credential and protected Owner security values in §15.11, and installation proof and handover execution in Group 04 §11. All previously approved lifecycle, identity, entitlement, configuration, authority and data-protection constraints remain binding except the expressly approved protected Owner security and starting-default additions in those source clauses. No separate setup engine, account context, lifecycle state or mandatory wizard is introduced. This decision does not prescribe a separate Sub-Portal initialization workflow.

**MPI.R001 — Exact installation inputs.** Before finalization, use the existing canonical identity, ownership and account validators, not a separate identity model. Required: exact authorized target and operator/authorization reference, canonical platform identity, actual Main Portal Legal Identity with applicable legal name/form and necessary particulars, its distinct Professional Identity including actual display/trading name and validated association, one or more valid independent Owner records and links, exact intended protected account subject (sufficient identification under the approved account contract), mandatory verified email, system-assigned User Code, explicitly selected initial credential mode, effective protected security policy and qualified protected communication references. Required personal proofs, password, TOTP enrollment and non-secret final confirmation follow INS. Optional mobile/username only under §15.11.3. Registered address, PAN/CIN/GSTIN and additional statutory particulars are required at installation only to the extent necessary for valid applicable identity/ownership or law; otherwise collect before the operation that requires them. Professional operating address, contact, branding/logo and support particulars may be completed later unless an existing required identity or purpose-specific contract requires them earlier. Product name/domain are not the operator's legal name, verified sender or tax registration. Never manufacture facts, universally demand unrelated identifiers or duplicate legal and professional particulars.

**MPI.R002 — Pre-admission boundary.** Apply INS.R002–R005 and R011–R017: qualify actual environment, target database/schema, canonical trusted ingress, required registered operations/definitions, effective policy, exact operator authority, secret handling, recovery path and all protected-purpose routes required by the selected mode before issuing the live secret. The bounded console authority may stage only these required prerequisites and qualification configuration under CPR; owner personally completes proof within the effective attempt. Missing optional/unrelated channel, commercial plan, custom domain or support configuration is not an installation blocker. No public wizard, weaker proof fallback, ordinary access or unrelated business operation before Installed. Use the existing deadline, counters, cleanup and uncertain-outcome fencing.

**MPI.R003 — Atomic initialization and handover.** Apply INS.R018–R026 and IAP.R001–R006: commit the required singleton, legal/professional identity and ownership, protected Owner account/binding/designation, protected role/assignment, established credentials and verified mandatory MFA, required effective configuration references, evidence and secret consumption atomically. Verify actual committed Installed outcome before making the immutable User Code and non-secret first-login instructions available to the intended verified Owner via the Group 04 §11 handover contract. No auto-login, second root, reinstallation or alternate recovery credential. Independent external proof delivery is not part of a distributed atomic commit.

**MPI.R004 — Initialization inventory contract.** Extend the existing registered setting/operation/domain inventories and Requirement Map by a source-linked initialization allocation, not duplicate configuration definitions or values. Each applicable item identifies canonical source and stable definition/record/operation identity where registered, owning domain, initial category (fixed, system-created, development-registered, approved default, explicit input/configuration, conditional or optional), default/effective value and source via the canonical resolver, type/allowed bounds, authority and applicable context/override eligibility, required-before boundary, dependency/qualification, effective version, audit and acceptance reference. Register exact capabilities and source-derived identifiers at owning delivery packages. Before serving, verify the applicable entries against actual registration/configuration/evidence; no fabricated complete inventory or unregistered capability. The matrix below allocates all initial Foundation configuration families; source clauses govern exact values and additional applicable entries.

| Configuration family | Canonical source | Initial disposition and required-before boundary |
|---|---|---|
| Fixed product identity, India-only scope, regional/English/INR/IST boundaries | Master §§2,6B; Group 14 time contract; DWL.C01 | Fixed registered constraints; canonical ingress qualified before installation; display defaults use §6B |
| Main Portal identity and ownership, exact Owner account and proof | §§3.7,5.3,15.11; Groups 02–05; INS; IAP | Explicit validated inputs + system-generated identities at installation; minimum applicable fields per MPI.R001 |
| Protected root role, assignment and authority | §15.13 IAP.R001–R006 | System-created atomically; no extra root, ordinary assignment or default demo account |
| Security/identifier/credential/session/recovery policies | §15.11; Groups 04–05 | Registered approved defaults and explicit applicable overrides; protected Owner locked policy and selected setup mode before secret; ordinary effective policy before each account setup |
| Resource/Action/Permission, Normal/Sensitive, delegation eligibility, module/applicability, operation/setting/event/channel/classification/record-purpose definitions | §§6D–6E,8–11,14; Groups 06–14; BA.R38–R42 | Development registration at owning package; required installation subset before use; no arbitrary runtime executable record, no hypothetical physical seed IDs |
| Four initial administrative template profiles and ordinary role/assignment governance | §15.13 IAP.R007–R012; Group 06 | Registered/eligible versioned profile before corresponding provisioning; explicit creation of entity-owned role only at authorized entity provisioning |
| Ordinary Users/Roles, scope, grants, Delegation, Direct Deny, clearance and Approval | Groups 03,05–10 | No automatically created ordinary user/role/authority/policy records merely by installation; explicitly create as needed under existing rules; no applicable approval configuration means existing no-workflow rule, invalid config fails closed |
| Global Business Settings and applicable reference data | §§6B,10; 06A | Approved starting values resolved by source; choose actual calendars, working hours, applicable reference data and supported unit preferences before dependent use |
| Mapping request validity | Group 01 | Existing approved default, applicable settings before registered mapping operation |
| Protected-purpose communication | Group 04 INS/SES; Group 12 CPR and protected-purpose rules | Register required purposes/templates and qualify actual selected channel/connection/sender/registration/route before proof; only bounded installation effects before Installed |
| Ordinary communication, notification and consent | Group 12 §§8–15; SES.R029 | Registered definitions, source-approved defaults and eligible policy/template versions; configure/qualify applicable real routes, consent and selection before dispatch; optional channels disabled/non-serving until eligible |
| Module availability and entitlements | Group 11; §14.4 | Registered eligible capabilities and explicit availability/restrictions; never infer default enable, paid grant or future module implementation |
| Commercial products, plans, add-ons, agreements, price books, financial accounts/periods, payments and tax particulars | Group 11; §14 | Two families/four types registered; no automatic live or fabricated draft production products, prices, terms, agreements, trials or payment evidence. Authorized actual records and qualification before dependent operation, including applicable capacity for creation; keep entity creation and commercial activation independent |
| File/document/storage/search/report services | Group 14; Groups 11–13; 06B | Registered contracts; actual storage, security validation/scanner and applicable capacity qualified before dependent operation; no storage secret in ordinary settings |
| Domain/White Label and native clients | DWL §9; Group 04; 09 | Existing canonical boundary and defaults; custom host, branding, Desktop/Mobile remain conditional on exact applicable eligibility and qualification, not initial install requirement |
| Support desk, queues, calendars, SLA/OLA, escalation and attachments | Group 15 SUP.R003,R014,R016,R018,R021–R024,R033,R051 | Registered applicable types and approved defaults; actual responsible desk/eligible queue, members, policy/calendar and route before dependent operations; no fabricated team, service hours, contractual SLA or paid support grant |
| Retention, legal preservation, cleanup and backups | Group 13; Group 14; 10D | Existing engineering defaults and mandatory record protection from first applicable operation; actual legal/contract/placement, backup/restore, monitoring and resilience qualification at applicable gates; no automatic permanent business disposal |
| Technical reliability and operational settings | Group 14 14.05/14.11 and engineering matrices | Existing approved defaults and bounds; implementation/load/provider-dependent limits qualified before dependent operation; secrets and infrastructure remain under authorized environment governance |

**MPI.R005 — Initial record policy.** Required installation records are only those in INS/IAP and MPI.R001–R003. Register canonical catalogue entries and resolve approved defaults as the applicable capability is delivered; distinguish supported definition, default, configured record, qualification and effective applicability. Do not create sample users, ordinary roles, tenants, units, business transactions, default production plans/agreements, invented provider credentials, false send/payment evidence or phantom support staff. Eligible initial administrative profiles must be available before their provisioning operations, not prematurely materialized as unit roles. Existing explicit required protected-purpose and session-security defaults remain governed by their source; a default does not activate an invalid configuration. Explicitly authorized actual Main Portal configuration may establish eligible records via existing operation contracts.

**MPI.R006 — First login and setup.** After Installed and actual Group 04 normal authentication, the protected Owner may use all currently registered, implemented, qualified and eligible operations under §15.13. Provide a clear English Main Portal initial configuration overview/guide within the existing admin UI, reflecting backend-derived missing required prerequisites, optional/not-applicable items, effective configuration and remediation entry points. Start at first login and remain available for later review; no separate public wizard, mandatory sequential screen completion, setup-only ordinary session, manual checkbox authority or global setup-completion flag. Use existing owner-domain settings operations with audited actual commits. Save/resume across logout/restart using persisted authoritative records and current versions; previously committed changes remain valid, failed operations roll back their own required atomic boundary, and uncertain outcomes follow existing reconciliation. Do not recreate or reset configured values when revisiting the guide. Exact screen layout and source identifiers are delivery details.

**MPI.R007 — Dependency and readiness allocation.** Follow the partial order below; independent settings may be configured in parallel where prerequisites pass. This is an operational configuration order, not replacement of the approved development sequence. Determine readiness dynamically for the requested exact operation through the existing central operation contract, not a new authorization or readiness engine. Current authorization, independent identity/account/entity lifecycle, commercial eligibility, configuration version, provider qualification, purpose, protected safety/proof, audit and domain validation remain mandatory as applicable. Invalid/absent required prerequisites deny or keep only dependent operations non-serving; optional unconfigured services do not block unrelated eligible operations. The Super Administrator retains supreme authority to administer and remedy eligible prerequisites, but cannot execute an unsupported or invalid operation.

| Operation family | Required prerequisite allocation |
|---|---|
| Pre-admission and finalization | MPI.R001–R003; INS exact proof/qualification, current required settings and atomic outcome |
| First and subsequent Owner login | Installed, valid canonical ingress, manually entered exact committed User Code on first login and ordinary account/credential/MFA/session eligibility. Handover is a supported identifier-delivery operation, not an additional authentication factor or persisted admission gate. |
| Common settings, identity, security and ordinary user/role administration | Current registered owner-domain operation, exact identity/profile, policy, eligible catalogue/authority; for user creation selected effective setup mode and applicable qualified route; no unrelated commercial or optional-provider dependency |
| Sub-Portal / Organization provisioning | Existing IAP.R007–R016 and applicable 08B contracts: authorized identity, independent complete provisioning, designated account, eligible profile, policy/credential route, role/association/scope/grant, applicable capacity and independent state; do not add universal paid-active subscription requirement |
| Distributor / Shop provisioning | Existing IAP.R010–R016 and 08C: valid parent, independent complete provisioning, eligible role/account/scope/association, applicable combined capacity and credential rules |
| Commercial activation / financial effects | Group 11: eligible published terms, capacity, verified payment or approved activation condition, relevant financial/legal configuration and evidence |
| Notification / security proof dispatch | Group 04/12: registered exact purpose, eligible policy/template, recipient, channel, connection/sender/registration/route, applicable proof/consent and entitlement; no fake success |
| Basic/premium support, attachment and SLA | Group 15 and applicable commercial, storage, routing, responsible desk, policy/calendar and security contracts; no assumed service contract |
| Custom host / branding / native use | DWL, Group 04 and applicable entitlement, DNS/TLS/host, client/device qualification |
| Retention / archival / disposal / recovery / release | Group 13/14 and actual applicable legal, hold, recovery, evidence and delivery gates |

**MPI.R008 — Synchronization and protection.** Apply BA.R42, approved versioning, idempotency, uniqueness and central operation contracts. Controlled registration/synchronization, not uncontrolled boot-time writes; repeat install/startup, restore, migration or retry cannot duplicate root or identity, reset user-edited settings, resurrect secrets, rewrite accepted history, overwrite valid overrides or imply activation. New supported definitions resolve their eligible default only where applicable and no existing valid authorized value is displaced; new registered eligible permissions are available to the protected Owner under IAP, never automatically expand ordinary roles. Protect mandatory credentials and identity continuity; reject lockout or unsafe policy, maintain audit of actual changes and independent external effects. No additional state, engine, data owner, commercial grant or separate SSOT.

**MPI.R009 — Acceptance and delivery.** Apply existing INS, IAP, domain scenarios and all 22 Foundation gates, with the following targeted integrated checks. Use existing source-derived test/evidence registration at delivery. No new stage, separate global readiness gate, physical schema, production configuration, implementation or deployment authorization is created.

| Check | Case | Required outcome |
|---|---|---|
| MPI.S001 | Required vs conditional input | Missing necessary identity/owner/setting or unsafe proof route blocks affected installation; optional unrelated service does not; no invented legal particulars |
| MPI.S002 | Effective policy | Explicit Owner mode and mandatory protected password/MFA policy enforced across install/change/recovery; ordinary starting mode uses valid applicable policy; no invalid/weaker fallback |
| MPI.S003 | Handover / uncertain outcome | Intended verified Owner obtains same committed code after success or reconciled commit, no second root, disclosure of secrets or auto-login; wrong actor denied |
| MPI.S004 | Initial record and catalogue integrity | Required records atomically complete; no extra ordinary user/role, business, false commercial/support/provider records; eligible profiles only at appropriate boundary |
| MPI.S005 | Restart / synchronization / upgrade | No duplicate, reset, stale proof or uncontrolled write; approved changes retained, new eligible root capabilities available without expanding ordinary roles |
| MPI.S006 | Effective defaults | Verify canonical value/source/bounds and authorized override including §6B; no presentation mutation of authoritative data; no fabricated effective provider/plan |
| MPI.S007 | Partial configuration and first login | Eligible root administration and remediation remain available; overview derives real prerequisites; logout/resume and stale/failed edit safe |
| MPI.S008 | Dependency isolation | Missing optional channel/domain/support setup cannot block unrelated eligible work; missing necessary route/entitlement/qualification blocks affected operation without reducing supreme authority |
| MPI.S009 | Onboarding readiness | IAP and capacity/profile/credential dependencies pass before eligible provisioning; independent entity and commercial activation, no phantom entitlement |
| MPI.S010 | Regression and audit | Revalidate current config/qualification after changes, failure/uncertainty fenced, preserve ordinary rules, existing gates, proof secrecy and audit; test applicable paths and actual delivery evidence |

Allocate MPI to existing GF-01/02/03/04 foundations, GF-05A–C installation and first login, GF-06A–E common configuration, GF-07 commercial, GF-08 onboarding, GF-09 applicable domain/client, GF-10 resilience and GF-11 cumulative acceptance. Use the single Foundation Requirement Map and Status Register; no alternative sequencing or status authority.

### 15.15 Sub-Portal Initialization and Operational Configuration Governance (approved)

The Project Owner approved Option C (governed provisioning with dynamic operational readiness), all eighteen SPI rules and twenty-eight scenarios, the explicit six-state Sub-Portal lifecycle applicability without Customer cascade, and the universal no-public-registration boundary on 8 December 2026. Apply §§3.3,3.7,5.3,6.2–6.5,6B,7.3,10,13,14,15.4,15.11–15.14,16 and the owning Groups/supplements. This is the composition and readiness contract, not another source of domain values. No independent installation, Tenant, account context, root role, configuration engine, lifecycle, authorization mechanism or global setup gate.

**SPI.R001 — Identity and independence.** Sub-Portal is an independent Service Provider business, not a Customer Tenant or structural parent of its customers. Use existing legal/professional identity, ownership and current Provider relationship contracts. No peer or upstream authority or ownership-derived access.

**SPI.R002 — Authorized provisioning and inputs.** Apply the exclusive Main Portal creation and first-account boundary and universal no-public-registration rule in §15.4 and IAP.R007–R016. Require actual legal name/form, professional/trading name and validated association, exact intended initial administrator identity and mandatory email, eligible administrative template/version, effective credential policy and qualified applicable route, capacity and other mandatory inputs. Mobile/username optional under §15.11.3; statutory identifiers/address and operational contact/brand particulars required only where applicable identity, legal or operation contract requires. No public URL/API, sign-up, self-provisioning, manufactured data, custom-host prerequisite or ordinary console installation.

**SPI.R003 — Initial administrative account.** Main Portal establishes the first exact Provider Account and designation, entity-owned initial Role from the existing eligible Sub-Portal template, explicit association, scope and grant/management authority under IAP.R007–R008,R011–R016. No protected Super Administrator, blanket grant-all, automatic future permission expansion or designation-derived authority. Subsequent eligible account creation occurs only after authenticated authorized administration under §15.4; preserve Main Portal and same-context authorized account-management jurisdiction.

**SPI.R004 — Credential establishment and handover.** Use ordinary effective policy and Group 04/05; default and allowable modes remain in §15.11, including ordinary Optional MFA default and explicit applicable Mandatory MFA governance. Provide the committed immutable User Code and non-secret setup instructions to the intended account holder through an authorized purpose-bound qualified communication or governed disclosure, with exact subject/context, secret-safe audit and no registration/setup/activation link. No public identifier discovery; forgotten code uses the existing authorized read/identity boundary, never changes the code or creates another account. Existing restricted proof, mandatory email verification, password, MFA and Account Activation are separate from creation; first normal login manually enters User Code. INS console recovery/handover is protected Main Portal-only. Mandatory MFA for designated Provider administrators is an available recommended configuration, not a new universal default.

**SPI.R005 — Atomic provisioning and failure.** Apply IAP.R013–R016 to mandatory identity, account/binding/designation, role, assignment, association, scope, grants, required configuration, applicable capacity and audit; no incomplete mandatory records. Revalidate participating authorizations/versions; rollback, concurrency safety and idempotency. External proof delivery remains separate; failure does not recreate the entity or activate an unverified account; reconcile uncertain outcome before retry.

**SPI.R006 — Source-linked inventory.** Reuse MPI.R004 and existing registered inventories/resolver for the exact Provider context; identify owning domain, canonical source, initial category, actual/default/effective value and source, bounds, authority, applicability, override, dependency, required-before boundary, version and acceptance. No duplicate values or invented capability. Include identity, security, provider governance, commercial, communication, storage, support, domain/brand, retention and operational families according to the owning contracts.

**SPI.R007 — Defaults and overrides.** Apply §§6B,10 and registered setting rules. Fixed India/INR/IST/English UI and Stable Core constraints remain locked; inherited effective defaults apply only on approved paths. Provider settings require explicit applicable authority and override eligibility, cannot alter upstream/peer or Customer internal settings by Provider association. Preserve valid overrides, source values and audit. English remains permanent default/preferred communication language under Group 12, with explicitly configured eligible purpose-specific variants only.

**SPI.R008 — First login and configuration overview.** After Main Portal provisioning and actual ordinary credential establishment, the initial designated Provider administrator enters through normal eligible login and configures the Sub-Portal through authorized owner-domain operations, including applicable Plan selection/conversion under §14.8. Reuse the common MPI.R006 overview for current Provider context, English UI, effective configuration/source, missing applicable prerequisites, optional/not-applicable items and authorized remediation. No public setup wizard, independent registration, global completion flag or mandatory sequential configuration; save/resume reflects committed records. Main Portal retains its separately authorized governance and recovery jurisdiction.

**SPI.R009 — Initial records and synchronization.** Create only mandatory valid IAP records including the §14.8 initial Subscription; resolve defaults via canonical resolver and register eligible definitions at owning delivery. No duplicate global catalogues, extra demo users/roles, fabricated plans/agreements, entitlements, customer records, routes/credentials, staff or financial effects. Use MPI.R008/BA.R42 controlled synchronization; preserve existing authorized values, identities, proofs and history across retry, restore, restart and upgrade.

**SPI.R010 — Commercial eligibility.** Group 11 and Master §14 govern independent Provider Subscription, accepted agreement/version and commercial roles. Main Portal exclusively governs Service Provider plans, common catalogue, model and bounds; eligible Provider configures Customer offerings within authorized agreements/price bounds. Existing Commission, Wholesale 2A/2B and Direct models, independent collection, seller/issuer, settlement and ledger apply. Apply §14.8 approved initial Trial or valid selected regular Plan before first User allocation within IAP. No fabricated production terms, separate free allocation, universal paid-active creation prerequisite or other automatic activation from identity/account creation.

**SPI.R011 — Capacity and onboarding.** Apply IAP and Group 11 actual applicable Provider Customer Capacity and User Capacity (including initial account), distinct from Organization combined Business Unit Capacity. Enforce atomic allocation, concurrent limits and rollback. Authenticated eligible Provider may independently complete authorized Organization onboarding including initial Customer designation under IAP.R011–R014; no Main Portal action or registry prerequisite, no public creation, no continuing Provider internal Customer authority. Validate actual commercial and credential prerequisites by exact operation, not unrelated optional settings.

**SPI.R012 — Communication.** Use Group 12 CPR and registered purpose, policy, templates, consent, provider definition/connection/sender/external registration/route, qualification and entitlement. Authorized shared connection only under existing rights and isolation; no secret disclosure, unqualified route, cross-brand fallback or fake delivery. Initial account proof uses applicable qualified route, not a new Provider-owned route requirement; missing optional channel blocks only dependent operations.

**SPI.R013 — Domain and White Label.** Apply the Domain and White Label supplement: optional eligible one active custom hostname, separate domain.custom and branding.custom entitlements, exact host, DNS/TLS/control, legal attribution, canonical entry and session binding. No custom-domain installation, public registration, new account context, legal impersonation or universal prerequisite.

**SPI.R014 — Support.** Use Group 15 shared Support domain, actual authorized Provider desk/team/queue, staff, calendar, SLA policy, routing and qualified communication before dependent handling. No fictitious staff, contractual SLA or entitlement. Customer support routes to current Primary Service Provider; upstream IAR and restricted mandates follow existing boundaries; no general Customer internal access or false cross-brand fallback.

**SPI.R015 — Authority boundaries.** Use central authorization, existing ordinary role/permission/scope/grant, restriction, approval and clearance rules; no peer/upstream scope, global catalogue writes, ownership mutation, Customer designation/recovery or Customer internal administration through Provider relationship. Existing local nondelegatable designation replacement and Main Portal-exclusive designated-account administrative recovery remain unchanged; preserve lockout protection.

**SPI.R016 — Operation-specific readiness.** Use MPI.R007 and the existing operation contract to resolve exact current prerequisites: normal login (account, proof, host, session); settings (authority, applicability); user creation (capacity, profile, proof route); Organization onboarding (IAP, applicable capacity and eligibility); sale/payment (eligible terms, collector and financial configuration); communications (exact qualified route/purpose); support (actual desk and eligible actor); custom host (entitlement and qualification). No universal completion or unrelated optional prerequisite; no authorization or entitlement bypass. Keep only dependent operations non-serving when a prerequisite fails, within applicable lifecycle and restricted-purpose rules.

**SPI.R017 — Lifecycle and continuity.** Apply §13.11, §§14.10-A,16 and owning lifecycle contracts. Six common operational states, no Customer cascade, no implicit Customer subscription cancellation, ownership change, migration or automatic restoration. Fence current ineligible Provider access/work, preserve authorized continuity/historical paths and resolve applicable closure prerequisites. No alternate state matrix here.

**SPI.R018 — Acceptance and delivery.** Apply all source rules/scenarios and existing twenty-two Foundation gates. Use the single Requirement Map, Roadmap and Status Register; trace exact registered operations, settings, tests and evidence at owning packages. No additional stage, separate acceptance authority, physical schema or authorization to develop/deploy.

| Scenario | Case | Required outcome |
|---|---|---|
| SPI.S001 | Valid creation | Authenticated authorized Main Portal provisions exact Sub-Portal and first account; required records complete |
| SPI.S002 | Missing ownership | Permit otherwise eligible Sub-Portal creation, first login and operations without recorded ownership; separate authorized Main Portal registry writes only |
| SPI.S003 | Unauthorized/public creation | Reject unauthenticated, self-registration, public URL/API and wrong-context entity/account creation on all hosts/clients; restricted setup cannot provision |
| SPI.S004 | Duplicate/concurrency | Idempotent exact creation, unique identity/designation, conflicting attempts fenced |
| SPI.S005 | Initial authority | Exact binding/designation/profile/role/association/scope/grants, no second root |
| SPI.S006 | Context isolation | Provider and Customer accounts/operations independently evaluated |
| SPI.S007 | Credential and handover | Committed same code, verified exact subject, email/setup proof, no links or public discovery; first login manual code |
| SPI.S008 | MFA/setup | Effective applicable MFA and credential policy; failure cannot admit account or bypass proof |
| SPI.S009 | Failure/reconciliation | Atomic rollback of mandatory records; failed external delivery does not recreate or activate |
| SPI.S010 | Defaults | Canonical effective values/source, valid inheritance and no duplicate settings |
| SPI.S011 | Override | Reject unauthorized, out-of-bound, peer/upstream/customer-impacting override |
| SPI.S012 | Restart | Preserve valid configuration, credentials and history; no uncontrolled seed/reset |
| SPI.S013 | Partial setup | First administrator uses eligible normal login and existing settings; overview reflects actual prerequisites; later users created only through authorized logged-in operations |
| SPI.S014 | Optional host | Canonical eligible entry and unrelated operations not blocked by missing custom host |
| SPI.S015 | Communication | Reject ineligible route/sender/purpose and fake success; optional channel isolation |
| SPI.S016 | Capacity | Applicable User and Provider Customer capacity independent; concurrency and rollback |
| SPI.S017 | Agreement and price | Enforce current accepted model/terms/bounds; no invented price, grant or settlement |
| SPI.S018 | Commercial independence | Only the authorized initial onboarding Trial under §14.8; otherwise no implied Provider/Customer subscription activation/cancellation by entity or account action |
| SPI.S019 | Customer designation | Eligible Provider independently creates Organization and its first designated account only under IAP.R011; reject subsequent Customer designation/replacement, recovery and unrelated internal authority; no Main Portal action prerequisite |
| SPI.S020 | Peer access | Reject other Sub-Portal scope and access |
| SPI.S021 | Ownership | Sub-Portal write denied; authorized governed read only |
| SPI.S022 | Support | Current desk/brand routing and independent IAR, eligible actor and minimum projection |
| SPI.S023 | Suspension | All approved Sub-Portal lifecycle transitions enforced; fence ineligible Provider operations; no Customer cascade |
| SPI.S024 | Reactivation | Current eligibility and versions revalidated; no automatic grant or unrelated restoration |
| SPI.S025 | Closure/migration | Continuity, independent subscriptions/identity, obligations, preservation and historical provenance; no automatic transfer |
| SPI.S026 | Audit and SSOT | Canonical source-linked configuration/operations, actual outcomes, secret-safe history and audit |
| SPI.S027 | Replacement/lockout | Existing exact designation/recovery jurisdiction, eligible successor, independent recovery and lockout protection |
| SPI.S028 | Regression | Preserve MPI, IAP, INS, existing authorization, lifecycle, domain and all Foundation acceptance gates |

Allocate SPI through existing GF-01–GF-11 packages, with Sub-Portal operational provisioning at 08B, support at 08E, custom host/client qualification at 09, and migration/closure at 10. No new package or dependency sequence.

---

### 15.16 Organization Initialization and Operational Configuration Governance (approved)

The Project Owner approved Option C, governed Organization provisioning with dynamic operational readiness, OIP.R001–R020 and OIP.S001–S032, including the corrected Organization-first provisioning and network structure rule and its scenarios, on 8 December 2026. Apply §§3.5–3.7,5,6.3–6.5,6B,6D,7.4,10,12–16, the owning Groups and Domain and White Label supplement. Reuse the common MPI/SPI configuration and operation contracts; this section composes existing requirements, not a second source of domain values. No new Tenant type, account context, root role, lifecycle, configuration or authorization engine, network type, setup flag or development stage.

**OIP.R001 — Identity and Tenant independence.** Organization is an independent Customer Business with one primary logical Tenant context (§3.6), its own Legal/Professional Identity, ownership, records and current single Primary Service Provider (Main Portal Direct or eligible Sub-Portal). These facts remain distinct; service provision does not grant Customer-internal authority or ownership. Preserve exact Tenant and account isolation.

**OIP.R002 — Authenticated complete provisioning.** Apply §15.4, IAP.R011–R016 and SPI.R011. Authorized Main Portal may fully provision a direct or eligible indirect Organization; eligible authenticated Sub-Portal may independently complete Organization onboarding in its authorized Provider jurisdiction, including the initial Customer account/designation, role, assignment, association, scope and grants. No Main Portal action or Ownership Registry prerequisite, public registration, self-provisioning, invitation/activation/setup URL, new universal approval floor, or continuing Provider-derived Customer authority. Subsequent entity/account creation remains authenticated and authorized within existing jurisdiction.

**OIP.R003 — Mandatory and conditional inputs.** Require actual Legal Name/form, Professional/Trading Name and validated identity association, current eligible Primary Service Provider, exact initial administrator identity and mandatory email, eligible administrative profile/version, effective credential policy and qualified applicable route, applicable capacity and other mandatory integrity inputs. CBMS establishes the primary Tenant context and system identifiers. Mobile/username optional; statutory particulars/address and business contact details required where applicable legal, identity or operation contract requires them. Subscription and commercial activation follow Group 11 independently; no compulsory custom host, brand or child entity, fabricated value or blanket paid-active creation gate.

**OIP.R004 — Initial administrative account.** The authorized creating actor establishes the first exact Designated Customer Administrative Account through IAP.R007,R009,R011–R016, with independent Organization-owned initial Role, assignment, association, explicitly assigned scope and grant/management authority. The approved initial full-scope rule covers eligible current and future direct structural Distributor/Shop children, not foreign Organizations or mapped counterparties; no automatic expansion for ordinary users. No protected root, blanket grant-all, ownership-derived power or automatic grant from future template changes. Preserve designation/replacement and administrative recovery under §15.12.

**OIP.R005 — Atomic provisioning and failure.** Apply IAP.R013–R016 to required identity, Tenant context, Provider relationship, exact account/binding/designation, role, assignment, association, scope/grants, applicable allocation, required configuration and audit. Revalidate authorizations/versions; no incomplete mandatory records, duplicate creation or unsafe retry. External delivery is separate: reconcile uncertain outcomes, preserve committed identity and Pending Verification until proof succeeds; no fictitious verification or account activation.

**OIP.R006 — Credential establishment and User Code.** Reuse the ordinary §15.11 and Group 04/05 mechanisms and SPI.R004 purpose-bound handover contract for the intended exact Customer account; system-assigned immutable User Code, authorized safe disclosure, mandatory email verification, effective initial mode/channel, password and applicable MFA. First login manually enters User Code. No public code discovery, link-based registration, new identifier on retrieval, INS console handover/recovery or new security defaults. Preserve existing proof, non-enumeration, restricted admission and recovery jurisdiction.

**OIP.R007 — Source-linked initialization inventory.** Reuse MPI.R004 and registered inventories/resolver for actual Organization/Tenant applicability: owning domain/source, category, effective/default value, authority, bounds, overrides, dependencies, required-before boundary, version and acceptance. Cover identity, security, eligible business settings, commercial/capacity, module, communication, storage, support, domain/brand, clients, retention and technical operations under their existing owners. No copied catalogue or invented records.

**OIP.R008 — Configuration inheritance and overrides.** Apply §§6B,10: fixed India, INR, IST, English UI and Stable Core; permanent English default/preferred communication language with only approved purpose-specific variants. Organization governs eligible Customer settings and child defaults via explicit applicable paths; Distributor/Shop may override only where expressly allowed. Supported User preferences remain subordinate. Provider service settings do not become automatic Customer defaults. Preserve current effective policy, valid overrides, source values, version and audit; domain-specific legal, accounting, tax, payroll, inventory and transaction semantics remain with their owners.

**OIP.R009 — First login and overview.** After authorized provisioning and ordinary proof, the designated Customer Administrator uses eligible normal login to configure the Organization through existing owner-domain operations, including applicable Plan selection/conversion under §14.8. Reuse MPI.R006 common English overview with exact context, effective sources, actual missing prerequisites, optional/not-applicable settings and authorized remediation. Persist committed records and resume without reset. No public wizard, separate setup engine, mandatory sequence or global setup completion gate.

**OIP.R010 — Initial records and synchronization.** Establish only required IAP records and actual applicable configuration/allocations; use canonical defaults through the resolver. Except the required authorized initial Subscription under §14.8, no automatic extra users/roles, children, mappings, trial/subscription, fictional GST registration, stock, products, bank, opening balances, invoices, transactions, domains or duplicate catalogues. Apply MPI.R008 controlled synchronization across retries, restart, upgrade and restore; preserve valid overrides, identifiers and audit.

**OIP.R011 — Organization-first provisioning and network structure.** Apply §5.4 and existing exact parent/integrity rules. A valid Parent Organization must already exist before Distributor/Shop creation; bind it from creation. Organization creation neither requires nor automatically creates a child. Distribution, Retail and Hybrid Network retain their approved meanings as realized business arrangements; an Organization without children yet is not a fourth Network Type, independent initialization model, lifecycle state or configuration flag. Child creation follows OIP.R013 and the existing authorized capacity and administrative contracts. No mandatory completion of unrelated Organization settings.

**OIP.R012 — Subscription and capacity.** Apply Group 11 and §§14.1-A,14.4,14.5-A. Organization is the Customer Subscription Subject; eligible current/future direct units covered within purchased combined Business Unit Capacity, each eligible Distributor or Shop counts as one; no independent unit subscription or mandatory per-type split. Provider Customer Capacity, Customer User Capacity (including initial account), Desktop activation, storage and usage remain independent. Validate applicable actual allocation, concurrency/rollback and over-allocation; no fabricated payment, free capacity, universal paid-active creation requirement or arbitrary deletion/closure. Identity, account and commercial activation remain separate; preserve independently eligible security, recovery and commercial remediation.

**OIP.R013 — Child provisioning readiness.** Apply IAP.R010,R012–R016 and §15.4. Authorized Main Portal or authenticated eligible Organization actor independently completes child creation under an existing exact Parent with valid independent identity, applicable combined capacity and required administrative records, without Main Portal participation for the Organization path or an Ownership Registry prerequisite. Unit-owned initial Role is assigned to an eligible existing/new Organization Customer account with exact association and scope; authorized parent Administrator may hold it. Reuse existing accounts without extra User allocation; new accounts consume applicable capacity. No separate unit designation/context, subscription, structural grandchildren or public registration.

**OIP.R014 — Internal authority.** Use central RBAC/ABAC and existing catalogue/templates, role, assignment, association, scope/grant, delegation, deny/exception, approval, clearance and record protection contracts. Organization manages eligible own/child operations with explicit authority; future-child scope applies only under approved assignments. Mapping, ownership, Provider relationship and role name do not grant unrelated authority. Main Portal-controlled ownership and designated-account administrative recovery remain independent; preserve eligible nondelegatable local replacement and lockout protection.

**OIP.R015 — Module configuration and readiness.** Apply §§6D,14.4 and owning Module contracts: registered supported applicability, global availability, effective entitlement, eligible local settings, exact authority and domain readiness independently evaluated. No automatic enablement of all modules or grants from purchase, no unpurchased/unsupported/global-restricted activation. Module-specific identity references, GST, accounting, payroll, inventory, numbering, banking and other records remain with owning domains; overview may project applicable dependencies but not take ownership. No invented future module records or early implementation.

**OIP.R016 — Communication, domain and branding.** Apply Group 12 and Domain and White Label supplement. Eligible Organization-controlled purpose, template, sender and route only; shared connection under expressly authorized contract, no Provider credential/control inference, cross-brand fallback or fabricated delivery. Eligible canonical/provider/own hostname entry follows exact current account and host contract. Optional one active Organization custom hostname, separate domain.custom and branding.custom, supported Shop presentation only under approved applicability; no Distributor/Shop hostname or independent subscription. Preserve truthful legal attribution and distinct current Support identity.

**OIP.R017 — Clients and support.** Apply Group 04 client/session contracts: optional qualified Web/Desktop/Mobile, tenant-bound Desktop activation using expiring single-use secret and success-only capacity, one active Mobile instance per User, independent authentication/session limits. No forced native activation for unrelated Web operations. Group 15 governs actual current Primary Service Provider support, eligible affected entity/requester, restricted intake, brand, IAR, SLA and continuity; no new independent support provider or general Customer access.

**OIP.R018 — Lifecycle, cascade and migration.** Apply existing §§12,13,14.10-A,16 and owning contracts. No new states or transition matrix. Organization structural cascade only to direct children under §§13.4–13.7; exact snapshot/causation/version restoration and independent mapping eligibility, no foreign endpoint state cascade. Closure requires all direct children individually Closed and applicable preservation/obligations. Provider state does not cascade to Customer state (§13.11). Migration preserves Organization/Tenant identity, ownership, accounts/codes, internal structure, eligible configuration and data/history; revalidate authority, capacity, current commercial terms, support, routing and host/session eligibility; fence former Provider access, preserve original financial provenance and no automatic reset/transfer.

**OIP.R019 — Operation-specific readiness.** Apply MPI.R007 and registered owner-domain operation contracts to login, settings, user/role, child creation, mapping and acceptance, subscription/purchase, module operations, device activation, communications, support, domain and migration. Evaluate exact current actor/context, state, eligibility, capacity, proof, authority, configuration, applicable approval and audit. Only dependent operations are non-serving when prerequisite fails; no unrelated optional dependency, global completion flag or bypass. Preserve independently authorized remediation.

**OIP.R020 — Acceptance and delivery.** Trace all source requirements and OIP scenarios in the existing Requirement Map, Roadmap and single Status Register, with exact registered operation/setting/test/evidence at owning packages. Preserve existing 48 packages, dependencies, 22 Foundation gates, independent acceptance and coverage. No new stage, physical schema or development/deployment authorization.

| Scenario | Case | Required outcome |
|---|---|---|
| OIP.S001 | Direct provisioning | Authorized Main Portal creates valid Organization/Tenant and required records |
| OIP.S002 | Independent Provider provisioning | Eligible authenticated Provider completes Organization/Tenant, subscription, first Customer account/designation and all required administrative records without any separate Main Portal action; reject out-of-jurisdiction creation |
| OIP.S003 | Public creation | Deny public/self-registration on all hosts/clients/APIs; restricted proof cannot provision |
| OIP.S004 | Unauthorized Provider | Reject peer, unrelated and Provider-derived internal Customer authority |
| OIP.S005 | Independent ownership | Missing Owner Set does not block valid creation, first login or operations; reject invalid or unauthorized separate registry writes without affecting valid entity |
| OIP.S006 | Identity | Exact Organization and one primary Tenant context; no foreign account/data merge |
| OIP.S007 | Service Provider | One current eligible Primary Service Provider; independent business identity |
| OIP.S008 | Designation | Exact first Customer account and designation by the authorized creating actor under IAP.R011; deny subsequent Provider replacement or recovery |
| OIP.S009 | Initial authority | Valid profile/version, role, association, scope, grants; no second root |
| OIP.S010 | Atomic/concurrent creation | Rollback, idempotency, unique identities and applicable allocation |
| OIP.S011 | Credential/delivery | Same committed code, authorized disclosure, email/setup proof; failed delivery no recreation/activation |
| OIP.S012 | First login | Manual User Code and ordinary effective proof/MFA/host/session gates |
| OIP.S013 | Defaults | Resolve authoritative values/source and supported inheritance |
| OIP.S014 | Override | Deny unauthorized or out-of-bound configuration; preserve valid local override |
| OIP.S015 | Settings isolation | Provider/Customer settings separate; no peer/upstream propagation |
| OIP.S016 | Partial setup | Actual shared overview, resume and eligible operations without global gate |
| OIP.S017 | Organization-first creation | Reject child creation without valid existing Parent; Organization creation creates no fictitious unit |
| OIP.S018 | Network structure | Preserve three approved arrangements; no fourth type, initialization model or state |
| OIP.S019 | Combined capacity | Independent Provider/Customer/unit capacity; enforce applicable combined count and race/rollback |
| OIP.S020 | User capacity | Apply current independent account state and capacity; no artificial release or exemption |
| OIP.S021 | Child creation | Existing eligible exact Organization, authorized actor, independent complete creation, capacity and required records; deny invalid parent |
| OIP.S022 | Account reuse | Eligible existing/new Customer account and exact unit role/association; no duplicate allocation on reuse |
| OIP.S023 | Scope | Approved initial current/future direct-child scope; deny foreign and mapped counterpart authority |
| OIP.S024 | Module eligibility | Independent applicability, global restriction, entitlement, local configuration and permission |
| OIP.S025 | Domain ownership | Module-specific settings remain authoritative with owning Module; no fabricated records |
| OIP.S026 | Communication/host | Qualified purpose/sender/route, current host/context, optional branding and no cross-context leakage |
| OIP.S027 | Device/session | Tenant Desktop activation and User Mobile instance independent of authentication and session limits |
| OIP.S028 | Support | Current Provider routing and truthful brand; existing requester/IAR boundaries |
| OIP.S029 | Cascade | Exact Organization suspension/deactivation effects on direct children/mappings; no Provider/foreign cascade |
| OIP.S030 | Restoration/closure | Exact snapshot, version and causation; all children individually Closed before eligible closure |
| OIP.S031 | Migration | Same identity/context/codes/configuration/history; revalidate current authority/terms/routing, fence former Provider |
| OIP.S032 | Regression and SSOT | Secret-safe audit, lockout, canonical sources and all existing MPI/SPI/IAP/INS and Foundation gates preserved |

Allocate OIP through existing GF-01–GF-11 packages: Organization provisioning and first login at 08B, child administration at 08C, mapping at 08D, support at 08E, host/client qualification at 09, migration/closure at 10, cumulative verification at 11. No additional package or dependency sequence.

---

### 15.17 Business Unit Initialization and Operational Configuration Governance (approved)

The Project Owner approved Option C (common governed Business Unit provisioning with independent local readiness), BUI.R001–R022 and BUI.S001–S036 on 8 December 2026. Apply §§3.5–3.10,5,6B,6D–6E,7,9–16, Groups 01–15 and Domain and White Label Governance. Business Unit is the existing commercial counting concept covering Distributor and Shop, not a third entity type, account context or Tenant. This composition reuses IAP/MPI/SPI/OIP and the owning rules below; it neither replaces their authority nor creates duplicate settings, engines, definitions, states or development stages.

**BUI.R001 — Independent entity identity.** Apply §§3.9–3.10,5.1–5.2. Distributor and unified Shop remain distinct business entities with separate identity, records, operational role and applicable authority within their Organization's Customer Tenant. No independent Tenant, service-provider relationship, ownership-based Shop category or automatic common-identity data access.

**BUI.R002 — Organization-first structural boundary.** Apply §§3.9–3.10,5.4 and OIP.R011,R013. The exact valid Parent Organization must already exist and be established from creation; no standalone or multiply parented unit, structural children of either unit, automatic unit creation, fourth network type or additional lifecycle state. Mapping does not alter structural membership.

**BUI.R003 — Authenticated complete provisioning.** Apply §15.4 and IAP.R010–R016. Authorized Main Portal or eligible authenticated Organization actor independently completes authorized Distributor/Shop creation under the exact existing Parent, applicable Permission, Scope, eligibility and approval. No additional Main Portal action or Ownership Registry prerequisite for Organization creation of its units. Provider relationship alone grants no creation authority. Distributor and Shop cannot create structural children. No public/self-registration or new universal human approval floor.

**BUI.R004 — Mandatory and conditional inputs.** Validate existing exact Parent, required Professional Identity/name, eligible administrative template/version and administrative account selection, applicable capacity, required integrity inputs and qualified credential policy/route where a new account is required. CBMS allocates system identifiers. Legal Identity is optional under §5.2; legal form, PAN/CIN/GSTIN, addresses, contacts and presentation details only where applicable legal, identity or operation contracts require them. No compulsory mapping, separate account, custom host or invented information.

**BUI.R005 — Legal and Professional Identity independence.** Apply §§3.7,3.9–3.10,5.2 and owning identity/tax contracts. Professional Identity is required; own Legal Identity optional for both units. An applicable association to an eligible Legal Identity and any GST registration must be explicitly established and validated, not inferred from Parent, Owner, Provider, name or Mapping. Preserve legal/professional dimensions and independent GST assignment; no tax or legal eligibility by structure alone.

**BUI.R006 — Ownership governance.** Apply §5.3 and Group 02. Each unit has an independent informational Owner Set and Ownership Links when recorded by authorized Main Portal through separate registry operations. Missing ownership information does not block creation, activation, login or operations. Identical, overlapping or different recorded Owner Sets are valid; no inheritance, subordinate registry writes, ownership-derived authority or ownership lifecycle. Govern read-only disclosure under existing scope/field restrictions.

**BUI.R007 — Initial administrative Role.** Apply IAP.R007,R010,R012–R016: select eligible Distributor or Shop template/version, establish separate unit-owned initial Role, exact account assignment, association, scope and grant/management authority. Verify effective administration, not merely stored role name; no protected root, independent designation, blanket grant-all or automatic future template expansion.

**BUI.R008 — Existing/new Customer account selection.** Apply IAP.R010 and OIP.R013. An eligible parent Administrator may hold the initial unit Role, another eligible existing Organization Customer account may be assigned, or an eligible new Customer account may be provisioned. One account may hold separately authorized Roles/associations for multiple units; no compulsory new account per unit, cross-Organization binding, fourth/fifth context or extra User Capacity allocation on reuse.

**BUI.R009 — Atomic provisioning and failure reconciliation.** Apply IAP.R013–R016 and OIP.R005,R013 to required identity/Parent, applicable account/binding, role/assignment/association, scope/grants, allocation, applicable configuration and audit. Validate the creating actor's authority and applicable versions and uniqueness; reserve/commit/release applicable capacity atomically, rollback required records on failure and reconcile uncertainty before retry. External credential delivery remains separate; no partial mandatory entity records, duplicate User or fictitious activation.

**BUI.R010 — Credential establishment applicability.** Apply §15.11, Groups 04–05 and OIP.R006 to any new Customer account, including committed immutable User Code, ordinary effective mode, safe authorized handover, required email/password/proof/MFA, and first normal login. Reused eligible accounts retain their existing code, credentials, authenticator and session rules; assigning a unit does not itself trigger password reset, new code, MFA enrollment or forced login. Independently required reauthentication/proof and actual account eligibility remain binding. No public account provisioning.

**BUI.R011 — Exact business context selection.** After eligible Customer login, expose only authorized available business contexts, without unauthorized entity names/counts or record leakage. Context selection is an authorized working projection of existing exact account, Tenant, association and scope; not a permission grant, separate authentication, new session category or account binding. Backend validates exact target/context, current account/session, association, scope, Permission, restrictions and applicable operation prerequisites every time. Already eligible current session may use a newly assigned context subject to current checks; no forced relogin solely for creation.

**BUI.R012 — Local administrative authority and security.** Apply IAP.R010,R012,R015, OIP.R014, Groups 05–10 and existing session contracts. Local unit user/role/permission/scope administration requires explicit parent-granted effective eligible authority; otherwise authorized parent administers. No automatic upward, peer, mapped-counterparty, provider, global catalogue or ownership authority. Account-wide action requires existing exact jurisdiction and authority over the entire possible affected scope; unit association alone never authorizes account suspension, whole-account session revocation or recovery. Preserve authorized Main Portal/same-Organization recovery jurisdiction, local applicable limits, proof and lockout protection; no new unit recovery or session mode.

**BUI.R013 — Configuration inheritance and overrides.** Apply §§6B,10 and OIP.R008: fixed platform boundaries and approved Organization-to-direct-child setting inheritance; explicit supported local overrides only within authority, applicability and bounds. No inheritance through Mapping, sibling, ownership or Provider relationship; no duplicate defaults, global setting takeover of domain records, or unsupported user preference. Preserve canonical values, effective versions, authorized changes and audit.

**BUI.R014 — Common initialization overview.** Reuse MPI.R004,R006 and OIP.R007,R009 source-linked inventory/resolver and shared English overview for the exact unit. Show registered applicable identity, parent, governed ownership, administrative readiness, settings, module, capacity, communication, support and other actual prerequisites as authorized; distinguish required, inherited, optional, missing and not applicable. No independent wizard, completion flag, new setup engine or mandatory sequence. Existing authorized actor may configure without forced new login; new account must complete existing credential admission.

**BUI.R015 — Initial records and controlled synchronization.** Apply MPI.R008, OIP.R010 and IAP mandatory records. Create only required identity/parent, unit Role, eligible account association/assignment/scope/grants, applicable allocation/configuration/audit and a new account only if required by the selected authorized path. No independent Tenant/subscription/designation, automatic Mapping, sample users/stock/products/transactions or duplicate global catalogue. Preserve valid configuration, identifiers, credentials and history across retry, restart, restore and upgrade; no uncontrolled boot writes.

**BUI.R016 — Subscription and independent capacity.** Apply §§14.1-A,14.4,14.5-A and Group 11/OIP.R012. Organization Customer coverage and combined unit capacity govern both eligible types, each counts as one; no separate base/add-on/trial, per-type mandatory pool or per-unit independent commercial assignment. Existing account reuse does not add User count; new account consumes applicable User Capacity. Desktop, storage and usage separately measured under existing contracts. Apply actual reservations, state-based consumption/release, concurrency and over-allocation policy; no new free allocation or artificial closure/deletion. Mapping consumes no additional Business Unit allocation.

**BUI.R017 — Module applicability and domain ownership.** Apply §§6D–6E,14.4 and OIP.R015. Registered supported type, global availability, effective entitlement, local configuration, exact authority and owning-domain readiness independently govern each operation. Distributor/Shop use cases do not establish new module applicability or mandatory advanced Warehouse, POS, GST, payroll or other module. Preserve Inventory/Warehouse ownership and custody, legal/tax/financial records and source-domain contracts; overview projects readiness only. No fictional production records or early module implementation.

**BUI.R018 — Independent Distributor–Shop Mapping.** Apply §12 and Group 01 without modification. Mapping is optional for unit provisioning and unrelated eligible operations; only existing eligible endpoints, authorized initiation and independent Recipient decision. No automatic Mapping or acceptance, counterparty parent disclosure, ownership/structure/scope transfer or unrestricted data access; same or different Organization endpoints under approved rules. Transaction Exchange and Receiver Acceptance follow their exact existing Mapping/operation/domain contracts; preserve all seven states, original validity, duplicate prevention, final states and history.

**BUI.R019 — Lifecycle, cascade and restoration.** Apply §§12.6–12.8,13 and OIP.R018. Six existing entity states, individual unit change does not alter Parent, siblings or counterparty entity; only affected Mapping consequences under §12, Pending validity unchanged and no automatic acceptance or termination on closure. Parent-caused cascade and exact snapshot/causation/version restoration remain as approved; independent mapping reactivation only on current eligible endpoints, no revival of final records. Preserve separate account, commercial, ownership and archival lifecycle; independently validate closure, preservation and obligations. No new transition matrix.

**BUI.R020 — Communication, branding, clients and Support.** Apply Group 12, Group 04, Group 15 and DWL/OIP.R016–R017. Use actual eligible local communication purposes/routes under explicit Organization-governed authority; no independent engine or unqualified fallback. Both use eligible canonical/current Provider/Organization entry in Customer context; neither has own custom hostname. Distributor retains ordinary Professional Identity; advanced Shop presentation only under approved Organization-level branding entitlement and registered applicability. Desktop activation remains Tenant-bound, mobile instance User-bound, independent of account/session; no mandatory native activation. Support uses exact authorized affected entity, current Primary Service Provider, truthful brand, existing IAR and applicable approval; no new universal parent approval or independent service-provider system.

**BUI.R021 — Operation-specific readiness.** Apply MPI.R007, OIP.R019 and registered owner-domain contracts to exact unit access, settings, user/role administration, Mapping initiation/decision/exchange, module operations, communication, support and lifecycle. Evaluate current actor/context, state, proof, scope, permission, restrictions, entitlement, capacity, configuration, approval and integrity as applicable. Keep only dependent operations non-serving when prerequisite fails; missing Mapping or optional configuration does not block unrelated eligible operations. No global setup gate or bypass.

**BUI.R022 — Acceptance, SSOT and delivery governance.** Trace OIP/IAP and BUI rules/scenarios to existing Requirement Map, Roadmap, owner-domain registered operations/settings, tests and actual evidence. Preserve existing 48 packages/dependencies, 22 Foundation gates and independent coverage/acceptance. No new stage, schema, application development or deployment authorization.

| Scenario | Case | Required outcome |
|---|---|---|
| BUI.S001 | Distributor creation | Exact valid Distributor under existing Parent, all required records and authority; eligible Organization independently completes without Main Portal action |
| BUI.S002 | Shop creation | Exact unified Shop under existing Parent, all required records and authority; eligible Organization independently completes without Main Portal action |
| BUI.S003 | Missing Parent | Deny creation when exact valid Organization does not exist |
| BUI.S004 | Public creation | Deny public/self-registration across hosts/clients/APIs and restricted proof |
| BUI.S005 | Unauthorized Parent | Deny foreign or unauthorized Parent, scope and cross-Tenant creation |
| BUI.S006 | Structural integrity | Deny standalone or multiple parents; exact Parent from creation |
| BUI.S007 | Terminal entity | Deny structural children of Distributor or Shop |
| BUI.S008 | Professional Identity | Required valid Professional Identity; reject missing record |
| BUI.S009 | Legal Identity | Optional own Legal Identity; validate actual applicable association, no automatic inheritance |
| BUI.S010 | Independent ownership | Missing registry information does not block valid unit creation, login or operations; separate exclusive Main Portal writes, valid recorded Owner Set and governed disclosure |
| BUI.S011 | Parent Administrator | Eligible parent account assigned exact unit-owned initial Role and scope |
| BUI.S012 | Existing account reuse | Same eligible Customer account/code, no extra User allocation |
| BUI.S013 | New account | Authorized Customer binding, actual applicable capacity and ordinary proof |
| BUI.S014 | Atomic/concurrent creation | Required records/allocations rollback, uniqueness, idempotency and reconciliation |
| BUI.S015 | Credentials | Failed external delivery does not recreate/activate; reuse preserves credentials and existing proof requirements |
| BUI.S016 | Context selection | Exact eligible working context, no unauthorized discovery or data leakage |
| BUI.S017 | Multiple unit assignments | Separately authorized roles/associations on one account, no implicit cross-unit grant |
| BUI.S018 | Account-wide action | Reject authority insufficient for entire affected scope or recovery jurisdiction |
| BUI.S019 | Inheritance | Resolve canonical Organization and applicable platform defaults, no duplicate records |
| BUI.S020 | Override | Deny unauthorized or out-of-bound override, no sibling/Mapping propagation |
| BUI.S021 | Partial readiness | Common authorized overview, eligible current session, no global gate or forced relogin solely for assignment |
| BUI.S022 | Restart/restore | Preserve valid configuration, identity, credentials and history |
| BUI.S023 | Unit capacity | Existing combined pool, applicable state/reservation, concurrent limit and rollback |
| BUI.S024 | User capacity | Reuse distinct from new account and independent account lifecycle |
| BUI.S025 | Commercial boundary | Deny independent unit subscription/add-on/trial or new per-unit entitlement |
| BUI.S026 | Module eligibility | Registered applicability, global availability, entitlement, local setting and authority |
| BUI.S027 | Domain ownership | No duplicated module records or invented data, correct owner and actual readiness |
| BUI.S028 | Mapping creation | Separate eligible request/Recipient decision, no auto mapping from provisioning |
| BUI.S029 | Cross-Organization Mapping | Preserve exact endpoint/record boundaries, no parent disclosure or scope/ownership transfer |
| BUI.S030 | No Mapping | Unrelated eligible operations remain available; exchange requires applicable Mapping contract |
| BUI.S031 | Individual lifecycle | Only exact unit and affected Mapping effects; no Parent/sibling/counterparty entity cascade |
| BUI.S032 | Parent cascade | Existing snapshot, causation/version and current eligibility; preserve independent changes |
| BUI.S033 | Closure | Independent closure and Mapping effects, Pending original validity, no automatic termination |
| BUI.S034 | Communication/brand/client | Actual qualified purpose and entry, approved Shop presentation only, Tenant/User activation boundaries |
| BUI.S035 | Support | Exact authorized affected entity and current Provider routing, truthful brand, no universal parent approval |
| BUI.S036 | Regression and SSOT | Canonical sources, secret-safe audit, lockout and MPI/SPI/OIP/IAP/INS, Group 01 and Foundation gates preserved |

Allocate BUI through existing GF-01–GF-11: Organization prerequisite at 08B, Distributor/Shop provisioning and administration at 08C, mapping at 08D, Support at 08E, hosts/clients at 09, closure/migration/preservation at 10 and integrated acceptance at 11. No additional package or dependency sequence.

---

## 16. Sub-Portal migration and service continuity

### 16.1 Nature of migration

Sub-Portal migration is a complete service-provider migration. It is not a transfer of Tenant ownership, Business Identity, or data rights.

Under Main Portal governance, an eligible Customer Organization and its complete associated business structure may migrate between Main Portal Direct and a Sub-Portal, or between eligible Sub-Portals (§6.5 and §14.10-A). Service continuity for an entire affected Provider customer structure may be governed as applicable under §16.4; this does not merge Provider identities or silently transfer a commercial contract.

### 16.2 Migration boundary

Migration must include the complete authorized migrating Customer business scope and all information required to preserve its existing internal structure and service continuity, including as applicable:

- All subordinate business entities.
- The complete business structure and hierarchy.
- Associated business data and records.
- Users and relevant access associations.
- Business records and transactions.
- Documents and attachments.
- Configurations and operational settings.
- Relevant domain-specific History records and Audit Trail records, preserved separately and according to their respective retention rules.
- Other associated information necessary for complete continuity and integrity.

### 16.3 Invariants during migration

Migration must preserve:

- Each Business Identity.
- Business ownership and ownership boundaries.
- Tenant ownership and data rights.
- Existing internal business structure.
- Valid business relationships and their history.
- Data integrity and historical continuity.

The structural change is the applicable Service Provider relationship. Revalidate current Provider authority and apply independent commercial continuity, capacity, historical financial provenance and pending-operation governance under §14.10-A. Migration must not silently reassign ownership, merge businesses, or alter Tenant data rights.

An Organization-owned Custom Hostname and its Brand Profile are not transferred with a Service Provider relationship. Preserve the owning Organization identity and history, revalidate current entitlement, domain control and entry context, and fence stale former Provider routing/session applicability according to [Domain and White Label Governance, §6](CBMS-Domain-and-White-Label-Governance.md#6-domain-lifecycle-and-complete-contract).

### 16.4 Sub-Portal closure or ownership change

If a Sub-Portal closes or its ownership changes, its complete associated business structure and data must be capable of migration to another Sub-Portal or directly to Main Portal while preserving the invariants above.

Migration is a controlled, complete, integrity-verified capability. It is not merely reassignment of database records.

---

## 17. Data archival and object-storage principles

### 17.1 Provider-neutral abstraction

Long-term archival must be designed around an independent Object Storage Abstraction so that the archival system is not locked to a single object-storage provider. The architecture must support changing providers without redesigning the archival domain.

### 17.2 Archival requirements

The archival capability must support:

- Encryption of archived data.
- Complete export of business data and related files.
- Database records and associated documents/attachments.
- An archive manifest.
- Integrity verification and checksums.
- Secure access controls.
- Retention management under Main Portal policy.
- Restore capability.
- Domain-specific History records and Audit Trail records, preserved separately according to their respective retention rules.
- Verification of successful archival before deletion of the operational copy.

### 17.3 Separation from operational data

Archival is preservation, not continuation of normal operations. Removing an operational copy after the required download window and successful archival does not mean that the archived business history is erased or that ownership is transferred.

---

## 17A. Domain History and Audit Trail Management

### 17A.1 Mandatory separation

**Domain History** and **Audit Trail** are separate and independent record categories. They have different purposes, contents, structures, retention rules, and access permissions. They must not be merged into one table, one undifferentiated log, one combined domain History, or one permission domain. An event may create both records, but each is maintained independently for its own purpose.

### 17A.2 Domain-specific History and approved History domains

A History record set belongs to one clearly defined domain object, entity, or relationship. Each approved History domain must have its own dedicated domain-specific table/record set; a shared mixed-domain History table is not permitted. It records meaningful business changes and events that authorized business Users need to understand. It must contain only events and information belonging to that domain.

The History domains established in this baseline are:
1. **GST Registration History:** GST Registration and GST Registration Assignment events only.
2. **Distributor–Shop Mapping History:** events concerning the specific Distributor–Shop relationship only.
3. **Ownership History:** events concerning the relevant Owner ID, Ownership ID, and Ownership Link only.
4. **User Scope Mapping History:** events concerning the relevant User-to-entity/location scope assignment only.
5. **Business Entity Lifecycle History:** lifecycle state changes for one Organization, Distributor, or Shop, including the causal Lifecycle Operation and associated Snapshot reference. It contains only that entity's lifecycle events.
6. **Product/Item Declared Price History:** declared MRP, Manufacturer Suggested Retail Price / RRP, legally required unit-sale-price declarations, their product/package scope, source, declaration version, effective/recorded times, and authorized corrections or superseding declarations. It does not contain Sales transaction prices or Purchase transaction prices.
7. **Sales Pricing History:** Sales-owned Price Lists, Selling Price Records, Price Conditions, promotions/discount rules, effective-date changes, approvals, and authorized overrides. It does not replace the accepted Sales/POS transaction records or their Price Snapshots.
8. **Purchase Pricing History:** Purchase-owned supplier quotation/agreement/reference-price records, their terms, effective-date changes, approvals, and authorized overrides. It does not replace accepted Purchase transaction records or supplier invoice history.
9. **Inventory Cost and Valuation History:** Inventory-owned cost-reference, cost-formation, valuation-policy and valuation-result changes within Inventory's scope. It must not duplicate or replace the authoritative Inventory Ledger or accepted stock-movement records.
10. **HSN/SAC Registry History:** GST/Tax-owned official code records, descriptions, classification/tariff versions, sources, effective dates, corrections, supersessions, and retirements.
11. **Product/Service Tax Classification Assignment History:** GST/Tax-owned effective-dated assignments connecting Product Variants or eligible service/supply subjects to HSN/SAC codes, including source evidence, scope, review, correction, and approval events.
12. **GST Rate Rule History:** GST/Tax-owned GST Rate Applicability Rule versions, statutory notification references, rate components, conditions, effective dates, scheduled changes, corrections, supersessions, withdrawals, and expiry. It does not replace accepted transaction Tax Determination Snapshots.

A User ID or User profile change must never be inserted into GST Registration History, Ownership History, or Mapping History. A separate User account/profile History may be introduced only if a distinct business need is established and approved. Other History domains must not be assumed merely because Audit Trail records exist; each requires an explicit business requirement and a definition of scope, contents, permissions, and retention.

### 17A.3 History contents, integrity, and retention

Each History record set records only fields relevant to its own domain. As applicable, it may include affected domain object/relationship, event type, previous and new domain values/states, effective date/time, recorded date/time, reason, responsible actor, approver, and supporting reference. A significant domain change must not silently overwrite the only record of its previous state. Corrections must preserve the original entry and identify the correction or superseding event.

History must be preserved throughout the existence of the relevant Business Identity/business context. It must not be routinely purged or deleted while that business remains in existence. It may be removed only through authorized permanent disposal of the relevant business, or narrowly treated for affected personal data where a verified mandatory legal exception applies under Group 13 §13.10; non-affected history and essential lawful evidence remain preserved.

History may be available to multiple appropriately authorized Users. Its visibility is controlled by separate History permissions and applicable business scope. Permission to view History does not grant permission to perform the underlying action or to view the Audit Trail.

### 17A.4 Comprehensive system-wide Audit Trail

Audit Trail must capture all relevant system events and activities across CBMS in chronological order. Its coverage is not limited to the History domains above or to security events alone.

As applicable, Audit Trail includes successful and failed actions, creation and modification attempts, access and authentication events, User and Role changes, User Scope Mapping changes, Ownership Link changes, Business Relationship/Mapping changes, GST verification and assignment events, Price Record/Price List/Price Condition creation and changes, price overrides, price approvals and rejections, price-history access/export, HSN/SAC Registry changes, Product/Service Tax Classification Assignment changes, GST Rate Applicability Rule changes and approvals, tax-determination overrides, tax-history access/export, configuration changes, administrative actions, data exports, archival and deletion operations, and security events.

Audit Trail must capture sufficient context to reconstruct what happened, when, in which business/entity context, by whom or by what system process, and with what outcome. It may contain events from multiple domains in one chronological sequence. It does not replace any domain-specific History.

### 17A.5 Separate access permissions

1. History and Audit Trail must have separate access permissions.
2. A User may view relevant domain History without being allowed to view Audit Trail.
3. Audit Trail access is restricted to specifically authorized roles/Users under Main Portal governance and applicable security policy.
4. Access to one domain's History does not grant access to another domain's History.
5. Permission to view History does not grant permission to create, change, or revoke the underlying business object.
6. Audit Trail permission does not automatically grant access to all business History.
7. Viewing or exporting either record category is itself an activity captured in the Audit Trail, subject to applicable policy.

### 17A.6 Retention, archival, and deletion

Domain History is retained for the full lifetime of the relevant business context and may be removed only through authorized permanent disposal of that business, or narrowly treated for affected personal data where a verified mandatory legal exception applies under Group 13 §13.10. It must not be purged according to an Audit Trail retention schedule; non-affected history remains preserved.

Audit Trail has a separate retention and archival policy. It is not required to be permanent in every case. Retention periods, archival, and eligible deletion are governed by Main Portal policy and applicable legal, regulatory, contractual, and security requirements.

Business archival must preserve Domain History and Audit Trail separately where each remains within its applicable retention period. Their integrity, provenance, and access controls remain independently enforceable after archival or migration.

### 17A.7 Paired-record examples

When a GSTIN is changed, GST Registration History records only the previous and new GST registration/assignment, effective date, recorded date, reason, actor, and approver where applicable. The Audit Trail separately records relevant system events, including actor/session, request and outcome, verification, authorization, and approval events.

When a User ID is changed, that event is recorded in the comprehensive Audit Trail. It is not inserted into GST Registration History. A separate User History is permitted only if a distinct business need is approved.

When a Distributor–Shop Mapping is created, changed, deactivated, reactivated, terminated, or otherwise ends, the specific Mapping History records the business chronology of that relationship. The Audit Trail separately captures system events and actions associated with those operations.

When a Product Variant's HSN assignment changes or a GST rate notification changes an applicable rule, the relevant HSN/SAC Registry History, Classification Assignment History, or GST Rate Rule History records the corresponding domain chronology. The Audit Trail separately captures the actors, permissions, source/import process, approvals, failures, access, and resulting system events.

---

## 18. Stable Core, Configurable, Customizable, and Extensible design principles

All architectural decisions and capabilities must be evaluated using the Stable Core, Configurable, and Extensible principles, together with the additional design dimensions of customization, override capability, and applicability defined in Section 2.6. These are complementary design lenses, not mutually exclusive labels.

### 18.1 Stable Core

Stable Core contains fundamental protections and invariants that must not be made ordinary user-configurable options. It includes:

- Main Portal's permanent supreme authority.
- Authority flowing exclusively downward.
- No peer authority between Sub-Portals.
- Business Identity integrity.
- Ownership boundaries.
- Strict Business and Tenant Data Isolation.
- Strict Business Structure Hierarchy and Structural Integrity.
- Separation of Business Authority Scope from User/Role Permissions.
- Authorization integrity.
- Configuration guardrails and protection against unauthorized overrides.
- Relationship integrity.
- Data integrity.
- Security boundaries.
- Approval integrity.
- Audit integrity.
- Preservation of identity, ownership, and data rights during Service Provider migration.

### 18.2 Configurable

Configuration is allowed where a business requirement legitimately varies, provided the change remains within Main Portal governance, explicit permissions, and Stable Core boundaries.

The approved configurable approach includes:

- Default values and permitted business-specific overrides.
- Role-specific and User-specific permissions.
- Business-specific configuration.
- Delegated authority dimensions and limits.
- Approval requirements and patterns.
- Operational/business settings within system-defined bounds.
- Applicable lifecycle and archival policy settings within the governance model.

Configurability must not allow a lower level to weaken or bypass an immutable higher-level rule. Data Isolation and Business Structure Hierarchy and Structural Integrity are never configurable or overridable. Customization and configuration must be limited to the applicable business context and must not silently affect another business.

### 18.3 Extensible

The architecture must allow new capabilities to be added without fundamental redesign, using clear business boundaries and contracts. Extensibility includes the ability to introduce:

- New business-management modules.
- New integrations and APIs.
- New reports and analytics capabilities.
- New storage providers behind the Object Storage Abstraction.
- New Business Relationship types.
- New workflow and automation capabilities.
- New operational capabilities that remain consistent with the CBMS governance model.

Extensibility must not become an excuse for unnecessary abstraction or overengineering.

### 18.4 Customization, Override, and Applicability

- Customization may adapt only those product behaviours and choices that the governing Stable Core and Main Portal policies permit.
- Override is a controlled authority, not an inherent consequence of having access to a configuration screen. It requires explicit permission for the specific setting and business context.
- Applicability must be defined for every policy, configuration, workflow, permission, and extension where different business contexts may require different treatment.
- Business-specific customization and overrides must be isolated to their authorized context and must not propagate to sibling or unrelated businesses unless an explicit governing rule requires inheritance.
- None of these capabilities may weaken Data Isolation, Business Structure Hierarchy and Structural Integrity, ownership integrity, Main Portal supremacy, or other Stable Core constraints.

---

## 19. Required cross-concept invariants

The following statements summarize rules that must remain true across all future domain and technical designs.

1. Main Portal's authority scope covers the entire CBMS Ecosystem and cannot be restricted by a subordinate.
2. Authority flows downward only; no subordinate authority flows upward.
3. A Sub-Portal is an independently owned Service Provider, not a customer Tenant/Organization.
4. A Service Provider does not become the owner of the customer business by providing software services.
5. A customer's Business Identity and ownership remain unchanged when its Service Provider changes.
6. Organization, Distributor, and Shop are distinct entity types.
7. A Shop is the unified terminal structural entity directly under an Organization. Ownership and Legal Identity do not create separate Shop classifications.
8. Structural placement, Business Available Authority Scope, User Assigned Authority Scope, and Permissions are independent dimensions. A Distributor–Shop Mapping does not change structural placement or automatically grant additional authority.
9. A Distributor's Business Available Authority Scope includes itself; any additional Shop scope requires an explicit, separately authorized rule and is never created by Mapping alone.
10. A Shop retains its own Business Identity, ownership, and data boundary even when it has an authority relationship or Business Mapping with another business.
11. Business Available Authority Scope determines the business-level authority boundary; it does not itself assign any specific entity or location to a User or grant that User access. The User's specific entity/location scope is determined through explicit User Scope Mapping.
12. Every User must have an explicit valid User–Business association and explicit User Scope Mapping for the target entity. User level, title, Role, Owner identity, structural position, Business Available Authority Scope, or another Mapping does not automatically grant the full available scope.
13. Role/Permission determines what actions a User may perform; it cannot expand the User's assigned entity scope.
14. A valid action requires the target to be within the relevant Business Available Authority Scope and the User Assigned Authority Scope, together with the required Permission and any applicable approval/control.
15. Delegated Authority is constrained by Who, What, Where, Limits, and Duration.
16. Configuration defaults and inheritance flow downward. Overrides require explicit permission and must stay within system-defined bounds.
17. Configuration overrides may be granted to one business and withheld from another.
18. Approval requirements can vary by business, action, Role, and individual User.
19. Approval workflows support single, multiple, sequential, and parallel approval patterns.
20. Approval does not create an underlying action Permission.
21. Distributor–Shop Mapping is one specific Business Relationship Mapping type, not a universal definition or boundary for Mapping across CBMS; it is not ownership and does not grant unrestricted access.
22. Every Distributor and Shop must have exactly one direct Parent Organization when created; neither may be created unassigned, standalone, or with multiple structural parents.
23. A Distributor–Shop Mapping does not require either party to select, know, or disclose the other party's Parent Organization.
24. Distributor–Shop Mapping activation occurs directly after successful authorized Recipient Acceptance; no additional Initiator confirmation or Mapping-specific code verification is required.
25. An Active Mapping permits only Mapping-Type-authorized business transactions and necessary information exchange. It does not change ownership, Structural Membership, Parent Organization, or either party's Business Data Boundary, and it does not grant broad or unrestricted data access.
26. One Shop may map to multiple Distributors; each mapping is a separate relationship.
27. Ending a mapping does not close the Shop or terminate its other mappings.
28. Service Provider migration preserves Customer identity, ownership, data rights and internal structure. The structural change is the Service Provider relationship; independently governed commercial continuity, capacity, access and historical financial effects follow §14.10-A.
29. Operational data may be removed after the applicable download period only after archival is verified.
30. No User receives access to a business solely because the User, Owner, Service Provider, or another associated business has a relationship with it. Access requires explicit valid association, assigned scope, and Permissions.
31. Business and Tenant Data Isolation are strict Stable Core constraints and cannot be weakened through configuration, customization, extension, delegation, or override.
32. Business Structure Hierarchy and Structural Integrity are strict Stable Core constraints: invalid entity placement and parent–child arrangements cannot be created, configured, customized, delegated, or overridden.
33. Owner ID identifies an Owner; Ownership ID identifies one specific Ownership Link; neither is a User ID or Business ID.
34. Ownership Links identify informational ownership only, not business authority, equity percentages, financial shares, or economic interest. Ownership information never establishes operational eligibility (§5.3).
35. Ownership Links are informational and never determine Business Available Authority Scope, User Assigned Authority Scope, Authentication, Authorization, Permission Evaluation, Delegation, or Approval Eligibility.
36. Every feature, policy, configuration, workflow, permission, and extension must have deliberate applicability to the business contexts for which it is intended.
37. Scalability, configurability, extensibility, customization, override capability, and applicability must be considered throughout architecture design; none grants permission to violate Stable Core constraints.
38. A business-specific variation must remain within its authorized business context and must not silently affect another business.
39. Mapping is typed and purpose-specific. Distributor–Shop Mapping does not restrict or define other Mapping or Assignment types.
40. GST Registration Assignment may target any CBMS entity type/context enabled by Main Portal, subject to verified taxpayer identity, lawful registration coverage, and applicable GST rules; it is not limited to Distributor or Shop.
41. GSTIN eligibility is determined from the actual registered taxpayer, verified registration particulars, lawful Place of Business coverage, intended GST purpose, and applicable law. Owner ID, any Mapping, hierarchy, or service-provider association alone never establishes eligibility.
42. GST Registration Assignment does not transfer a GST registration or permit an unrelated legal person/distinct person to use that GSTIN.
43. User Scope Mapping, not merely a User's business level or Business Available Authority Scope, determines the specific entities/locations assigned to that User.
44. Domain History is maintained separately for each approved domain and contains only that domain's events. It is preserved for the lifetime of the relevant business context and is eligible for removal only through authorized permanent business disposal, subject to Group 13 §13.10 targeted legally required personal-data treatment, preservation of non-affected history, and essential lawful evidence.
45. Audit Trail is the comprehensive chronological record of relevant system events across all domains. It is separate from Domain History and follows its own retention policy; permanent retention is not universally required.
46. History and Audit Trail have separate record sets and access permissions. A business History may be visible to multiple authorized Users without granting those Users Audit Trail access.
47. Business Domain History and Audit Trail have separate governed purposes and are not project-decision chronology. Maintain current final project documentation under §21.3.
48. Every ownership-eligible Business Entity has an independent Owner ID Set and explicit Ownership Links. Organization, Distributor, and Shop Owner Sets may be identical, partially overlapping, or entirely different; structural membership does not determine or inherit Ownership. Main Portal and Sub-Portal use the same informational Ownership concept.
49. An Organization's suspension and deactivation apply the expressly defined Parent-Caused Cascade to its direct Distributor and Shop children. Child suspension or deactivation never changes the Parent Organization or sibling entity states.
50. Suspending or deactivating a Distributor or Shop affects only that entity and the applicable Mappings involving that endpoint. A remote mapping counterparty and its other relationships are not automatically suspended or deactivated.
51. Every multi-entity Parent-Caused Lifecycle Operation requires an immutable pre-operation Snapshot. Restoration is tied to the exact operation and restores only objects changed by that operation to their recorded previous states. Previously Deactivated/Closed objects and later independent state changes must not be overwritten.
52. Business Entity Lifecycle, Parent–Child Cascade, Mapping Lifecycle, Subscription Lifecycle, User Account Lifecycle, User–Business Association Lifecycle, and Credential/Authenticator Lifecycle remain separate, with only explicitly defined interactions between them.
53. Archived is an archival lifecycle status, not a normal Business Entity operational state. Business Entity Closure and Archival are separate.
54. A Subscription has an explicit Commercial Account and Subscription Subject in the applicable commercial context. Customer Subscription Coverage is Organization-wide for the Organization and all eligible existing and future structural Business Units; no mandatory per-unit Coverage Assignment is required (§14.3). Ownership, Mapping or Provider association does not extend entitlement across independent Organizations. Structural membership alone without an eligible Subscription does not create entitlement.
55. Plan and Add-on definitions are configurable and versioned, not hard-coded. Published Plan Versions preserve their contractual meaning; changes that alter that meaning require a new version.
56. Entitlements and Usage Limits govern commercial feature availability and capacity. They do not grant User Scope, Role, Permission, or action authorization.
57. Invoice, Payment, and Subscription statuses are independent. Past Due is a billing/Invoice condition, not a Subscription operational state. Subscription suspension, cancellation, or expiry does not itself deactivate a Business Entity or terminate a User Account.
58. Each Customer Business User Account belongs to exactly one Organization's Business Architecture. The same natural person may have separate accounts in multiple Organizations, each with a separate mandatory Email address, credentials and User Code, and a separate registered Mobile Number if one is supplied. Contact verification and optional identifier use follow §15.11.3; one account cannot cross Organization boundaries.
59. Every CBMS User Account has one portal-wide unique, system-generated, immutable six-character User Code formed by two uppercase English letters followed by four digits. It is read-only, never reused, and is not a secret or authorization grant.
60. The Organization chooses one of three initial credential-establishment modes for new Customer Business User Accounts: Email Temporary Password, OTP Password Setup, or Both Required. In Both Required mode, both methods must succeed.
61. A Temporary Password is a restricted, single-purpose bootstrap credential. Failed password storage does not by itself revoke it; it remains usable only for the restricted password-establishment process until success, expiry, or revocation.
62. OTP is a one-time, short-lived verification secret. Email, SMS, and WhatsApp are supported delivery channels under the approved account-establishment process; OTP is not treated as compromise-proof.
63. CBMS must never send any URL, hyperlink, URL-bearing button, or URL-resolving QR code to any person for any purpose or through any outbound communication channel. Account establishment and recovery must be completed without URL-based actions.
64. Invited is not a User Account state and the CBMS account model does not use invitation links. Authorized User provisioning and the approved initial credential-establishment process are used instead.
65. Platform-wide Services is a distinct Architecture Layer and Capability Group that provides shared governed capabilities without taking ownership of Business Module domain rules or authoritative business records.
66. The four approved Platform-wide Service Scopes are Ecosystem-wide, Service Provider-scoped, Tenant-scoped, and Business-context-scoped. Service Scope classifies service applicability and availability; it is not Business Authority Scope, User Assigned Authority Scope, ownership, or a Permission.
67. Platform-wide Services is organized into three approved groups—Platform Foundation Services, Shared Functional Services, and Platform Operations & Governance Services—and fifteen approved Categories as defined in Section 6A. A new Category or material change to the approved taxonomy requires explicit project-owner approval.
68. Category, Service, and Capability are distinct conceptual architecture levels. Their distinction does not prescribe separate applications, processes, databases, vendors, microservices, or deployment units.
69. Identity, Authentication, Authorization, and Security & Trust are separate responsibilities. Authorization evaluates the existing approved CBMS authority, scope, permission, delegation, and approval rules; it does not replace or redefine their authoritative sources.
70. Approval execution does not grant missing action Permission, User Assigned Authority Scope, Business Available Authority Scope, or other authority.
71. Communication & Notification, Event & Messaging, and Integration & API are separate responsibilities for human-facing communication, internal/platform event distribution, and external/system interfaces respectively. Technical connectivity, authentication, event subscription, or API credentials do not grant business authority.
72. Event publication, delivery, or consumption does not itself prove that a business transaction has completed or grant permission to access or change business data. Event processing must preserve context, authorization, idempotency, and Data Isolation.
73. Event & Messaging infrastructure, operational logs/traces/metrics, Domain History, and the comprehensive Audit Trail are distinct. Event queues and observability data never replace the separately governed Domain History or Audit Trail.
74. Audit & History Infrastructure must preserve the mandatory separation of Domain History and Audit Trail in their records, purposes, access permissions, and retention rules.
75. Every Platform-wide Service operation, event, message, search result, report, export, file retrieval, and background job must preserve the applicable Service Scope, business context, authorization, purpose limitation, and strict Business/Tenant Data Isolation.
76. A service's shared or ecosystem-wide availability does not grant unrestricted access to its operations or data. Service Scope never substitutes for explicit authorization.
77. Platform-wide Services do not alter Main Portal's permanent supreme authority, downward-only delegation, ownership boundaries, business structure, or any other Stable Core constraint.

78. CBMS's approved product and business market scope is India-only. Multi-country operation and international localization are not part of the approved scope.
79. The application UI is English-only. English permanently remains the Default and Preferred Communication Language; no User or entity may configure an alternative default, preferred, or recipient language. Explicitly configured and approved non-English communication-template variants remain supported only for eligible specific purposes under Group 12 and do not change English priority. Automatic translation and unapproved language fallback are prohibited.
80. INR is the only supported currency; IST / Asia/Kolkata is the only supported time zone. No lower-level configuration or User preference may introduce foreign currency or another time zone.
81. Indian number grouping, Indian regional/address references, and the approved Metric baseline with relevant India-use units govern shared presentation and reference conventions.
82. Global Business Settings provides shared defaults, preferences, and reference conventions; it does not take ownership of statutory determinations, authoritative business records, or domain-specific rules belonging to Business Modules.
83. Main Portal's mandatory India-only boundaries are non-overridable. Other eligible settings inherit through their expressly defined governance path and may be overridden only with explicit authority, applicability, and Permission.
84. Main Portal and Sub-Portal Service Provider settings form a governance path separate from the customer-business path. A Sub-Portal is not a structural parent of an Organization and has no automatic authority to override customer-business settings.
85. Organization may establish eligible defaults for its direct Distributor and Shop children. Child-level overrides and User presentation preferences are allowed only where explicitly applicable and authorized; neither may change authoritative business settings or affect unrelated contexts.
86. The default Financial Year is 1 April through 31 March. An alternative is permitted only where supported by applicable domain rules and explicitly authorized; the default is not a universal legal assertion.
87. Gregorian is the core System Calendar. Indian public, festival, and State/UT holiday references are separate shared calendar data and do not automatically determine statutory or module-specific obligations.
88. Date/time, language, number/currency, and unit display preferences must not alter authoritative timestamps, legal identity particulars, stored amounts, calculations, source quantities, or source units.
89. GST/Tax, Accounting, Human Resource Management, Payroll Management, Product/Item Management, Inventory Management, Finance/Payment, Business Identity, and other domain-specific responsibilities remain owned by their respective Business Modules. Global Business Settings may provide defaults/reference data without assuming domain ownership.
90. Accounting Management is an independent Business Module with authoritative ownership of its Accounting Policies, Chart of Accounts, Account Groups, Ledger Accounts, Voucher Types, Accounting Vouchers, Journal Entries, Ledger Postings, and Book-specific accounting records. It does not own the originating transactions or domain rules of other Business Modules.
91. CBMS's default Accounting model is Double-entry. Every posted Accounting Entry set must have equal total debit and credit. Accrual basis is the default for general-purpose Books; alternative recognition bases may be used only where applicable law and the relevant Accounting Framework permit them and an authorized policy enables them.
92. Every statutory Book of Accounts has exactly one accountable Legal Identity. Separate Legal Identities maintain separate authoritative statutory Books. Common Owner IDs, structural hierarchy, Service Provider association, shared Professional Identity branding, or Business Mapping never merges Books.
93. Multiple Professional Identities, branches, Shops, or operating locations under the same Legal Identity may be attributed within shared statutory Books through authorized Accounting Dimensions; a separate Professional Identity alone does not require a separate statutory Book.
94. Multiple Books under one Legal Identity require explicit accounting purposes, policies, ownership, scope, and reconciliation relationships. They must not create competing or ambiguous authoritative statutory records.
95. Consolidated reporting across eligible Books or Legal Identities is allowed only under applicable accounting/reporting rules and explicit authority. It does not merge underlying Books, Legal Identities, ownership, or Business/Tenant Data Boundaries.
96. Accounting Context, Book applicability, access, and posting authority are not inferred from Organization, Distributor, Shop, Tenant, Owner, User Role, Subscription Coverage, Service Provider association, or Distributor–Shop Mapping.
97. The applicable Accounting Framework is selected according to actual legal/entity classification, regulatory status, sector, reporting purpose, and effective authoritative requirements. Accounting framework or policy configuration cannot override mandatory requirements.
98. The default Financial Year remains 1 April through 31 March, subject to Section 6B and applicable domain requirements. Accounting Periods and closing controls are owned by Accounting.
99. The Chart of Accounts is hierarchical and includes Account Groups and Ledger Accounts. Protected foundational classifications and authorized business-specific extensions must coexist without undermining reporting or framework integrity.
100. Voucher Types classify Accounting Vouchers and govern numbering, structure, validation, approval, and posting. Authorized custom Voucher Types cannot bypass system controls, applicable Accounting Framework requirements, or source-domain ownership.
101. Every posted Accounting Voucher has a balanced set of debit and credit entries and a clear Book, period, source/provenance, and authorized posting reference. Voucher, Journal Entry, and Ledger Posting are related but distinct concepts.
102. Posted Accounting records must not be silently overwritten or destructively edited. Corrections require traceable, authorized reversal, adjustment, or correction records linked to the original record.
103. General Ledger balances are authoritative within a Book. Sub-ledger and bill-wise/outstanding detail must reconcile to the corresponding control Ledger Accounts. Original Customer/Supplier identities and commercial invoices remain owned by their source domains.
104. Cost Centres, Cost Categories, and other Accounting Dimensions are analytical accounting constructs. They do not create or alter Business Entities, Legal Identities, Business Structure, Ownership Links, User Scope, or Permissions.
105. Budgets and forecasts are planning records. Their creation or approval does not itself post a financial transaction or change the General Ledger; Accounting supplies actuals and accounting analysis but does not become the owner of enterprise-wide planning.
106. Accounting owns fixed-asset financial recognition and treatment, including capitalization, depreciation, impairment, revaluation where applicable, and disposal records. Physical asset custody and operational lifecycle remain separate Asset Management responsibilities.
107. Accounting owns its financial statement calculations and accounting reports. Shared Reporting Infrastructure may distribute or analyse them but does not assume accounting data or calculation ownership.
108. Sales Management, Purchase/Procurement Management, Point of Sale, Product/Item Management, Inventory Management, Warehouse Management, GST/Tax, Finance/Payment, Human Resource Management, Payroll Management, Subscription/Billing, and other domains retain ownership of their originating transactions, documents, operational states, statutory determinations, and source records. Accounting owns only the resulting accounting interpretation and accounting records.
109. A source transaction, Event Message, API response, invoice issuance, payment success, stock movement, warehouse task completion, payroll calculation, or POS checkout does not by itself prove that the corresponding Accounting Voucher has been validated and posted.
110. Source-to-accounting mappings and posting rules must be authorized, versioned, effective-dated, idempotent, and traceable. Corrections to source transactions must not silently rewrite previously posted accounting records.
111. External-system exchange profiles and adapters are optional, governed translation boundaries. No external vendor's data model, terminology, workflow, customization, or product behaviour defines CBMS's canonical Business Module or Shared Model architecture.
112. Customer onboarding data import must be limited to selected business-continuity data that is authorized, available, sufficiently reliable, and accepted by the relevant CBMS domain. Missing, unsupported, ambiguous, or insufficiently detailed data must be exposed for authorized completion; CBMS must not fabricate source facts.
113. Customer offboarding export must make the selected business-continuity data held in CBMS and authorized for export by the customer/business available in documented, validated formats supported by the intended destination where such support exists. Export does not promise recreation of a destination vendor's configuration/customizations or proprietary backup unless that exact capability is officially supported and validated.
114. Accounting Data Migration must identify its source, accountable identity, Book, period, mapping, and batch; stage, validate, detect duplicates, handle exceptions, reconcile, obtain authorization, preserve provenance, and verify accepted records.
115. Imported historical data is not authoritative posted accounting merely because it was uploaded. It becomes accepted/posted only after required validation, reconciliation, and approval. Unsupported or ambiguous records remain explicit exceptions.
116. Migration retries must be duplicate-safe and idempotent within their defined source and batch identity. Source identifiers, voucher references, dates, narrations, and available provenance must be preserved.
117. CA/Auditor access and Audit Data Package creation require explicit, purpose-limited, Business/Legal Identity, Book, period, and record scope, with read-only access by default. A CA/Auditor title alone grants no access.
118. An Audit Data Package is a scoped data/report export, not an audit opinion, certification, statutory return, or assurance of compliance. Cross-domain supporting records are included only through their owning Module's authorized contract and Permissions.
119. Accounting record retention follows the applicable law for the accountable entity and record category plus authorized platform policy. No single retention period is presumed to apply to every CBMS business or record.
120. Accounting operates within the fixed India-only and INR-only product boundaries. Foreign-currency accounting and multi-currency operation are outside the approved scope; source data containing foreign-currency transactions must not be silently converted to INR.
121. Business/Tenant Data Isolation, Legal Identity ownership, Book ownership, Double-entry integrity, posting traceability, and protected Accounting controls are non-overridable.
122. Business Modules, Shared Domain Models, Internal Platform Capabilities, Application Client Channels, External Connectivity Capabilities, and Cross-cutting Functions are distinct architectural classes. A Shared Model, Platform Service, client application, connector, or report is not automatically a Business Module.
123. Accounting Management, Product/Item Management, Inventory Management, Warehouse Management, Human Resource Management, and Payroll Management are separate domain owners. Product/Item Management owns Product/Variant catalogue identity and definitions; Inventory owns operational stock facts and traceability; Warehouse owns physical handling and execution. HR owns employment/personnel facts, Payroll owns payroll calculations/results, Finance/Payment owns payment execution/settlement, and Accounting owns financial postings.
124. Inventory Management owns authoritative stock quantities, stock states, reservations/availability, inventory movements, and valuation. Warehouse Management owns warehouse facilities/layout, storage locations, physical placement, handling units, and warehouse execution. Neither Module may replace the other's authoritative records.
125. Product/Item definitions, Inventory Position, and Warehouse physical placement are distinct concepts. Inventory and Warehouse consume the Product/Item reference but retain their own domain-specific stock and handling facts.
126. A simple Inventory Storage Location/godown is not automatically a fully configured Warehouse Management facility. Advanced WMS capabilities are optional by business applicability and must not be forced on every Organization, Distributor, or Shop.
127. The Warehouse Location hierarchy may include optional facility, warehouse, zone, storage type/section, aisle, rack, shelf/level, bin/slot, dock, and staging area levels. A Bin is the smallest independently addressable storage position where bin-level control is enabled; facilities need not use every level.
128. A Warehouse Counter/Workstation is an operational work point, not automatically a Storage Bin or stock location. A POS Counter is a separate POS responsibility. Stock physically held at a counter must have an explicit stock-holding location reference.
129. Internal/external warehouse classification must distinguish facility operator/control, physical/geographic relationship, property/occupancy relationship, inventory ownership, physical custody, and operational access. No single internal/external flag may be used to infer all these relationships.
130. External/third-party warehouse custody does not transfer stock ownership or confer access to the business's full Inventory or other Tenant data. Stock owner, custodian, facility operator, and authorized Users are separately identified.
131. Inventory quantity and valuation remain authoritative in Inventory Management. Warehouse physical placement and task execution remain authoritative in Warehouse Management. Shared Inventory Position and Warehouse Location contracts reconcile the respective views without creating duplicate stock ledgers.
132. Warehouse physical count or task completion is not itself an Inventory adjustment or proof of stock-ledger posting. Inventory changes require Inventory validation and authorization; warehouse execution evidence must be traceable.
133. User Account is distinct from Employee; HR job title is distinct from CBMS Role; Role is distinct from Permission; Authentication is distinct from Authorization; Approval is distinct from Permission; Subscription Entitlement is distinct from User Permission.
134. User/Identity, Role, Permission, Approval, Configuration, Notification, Event, API, Audit, Search/Reporting, File/Document, and Background Processing functions are Internal Platform Capabilities under Section 6A and relevant governance sections. They must not be duplicated as independent Business Modules without a separate domain-owner justification.
135. Reports and Analytics infrastructure is shared Platform-wide capability. The domain meaning, rules, authoritative calculations, and source data for each report remain with its Business Module.
136. Web, desktop, mobile, handheld, and other Application Clients are access/presentation channels. They must use authorized CBMS interfaces and may not bypass Business Module contracts or access authoritative storage directly.
137. External-system connectors, device integrations, and Portal-to-Portal interoperability use shared Integration & API/Event & Messaging capabilities while retaining domain-specific adapters, mappings, validation, authorization, and revocation. A vendor-specific adapter is implemented only where a supported business need justifies it.
138. External data must be translated into the appropriate CBMS domain contracts. Source-specific Inventory, storage, Accounting, Payroll, and other structures must not redefine CBMS's canonical models or be mapped beyond the semantics and detail actually supported by the source.
139. Portal-to-Portal exchange or central aggregation must preserve the source portal's authoritative ownership. Every dataset/field requires a source of truth, purpose, recipient, scope, mapping, provenance, synchronization policy, conflict rule, retention treatment, and revocation control. Portal federation does not merge Tenant, Business Identity, User, ownership, or authority boundaries.
140. Shared Domain Models are contracts and common concepts, not universal data stores or permission grants. Every shared model identifies field/entity ownership, authorized consumers, permitted operations, versioning, provenance, and applicable context.
141. A Source Transaction Reference, External Identifier, API credential, event subscription, Application Client registration, device identity, or synchronization relationship does not itself grant Business Authority, User Scope, Role, Permission, ownership, or unrestricted data access.
142. Inventory Management, Warehouse Management, Human Resource Management, Payroll Management, Product/Item Management, Sales Management, Purchase/Procurement Management, Point of Sale, GST/Tax, Finance/Payment, Asset Management, Business Planning, and other distinct domain responsibilities must not be merged merely because they share a workflow, data reference, report, application client, or integration.
143. A cross-Module process must preserve each Module's separate state, source record, validation, authorization, and correction lifecycle. Event/API delivery does not prove a domain transaction or downstream posting has completed.
144. Shared Product/Item, Unit/Packaging, Location/Facility, Inventory Position, Source Transaction, Accounting Posting, Workforce, External Identifier, Event, and Document references must have explicit authoritative owners and contracts; shared use never implies shared write authority.
145. Business Data Isolation, Tenant Data Isolation, Main Portal governance, explicit authority, domain ownership, and Stable Core rules apply to all internal and external integrations, client applications, warehouse operators, third-party providers, and portal synchronization.
146. CBMS must provide a coherent unified portal experience by composing independently governed Business Modules, Shared Domain Models, Internal Platform Capabilities, and External Connectivity. Unified access or workflow orchestration does not merge Module ownership, source records, business authority, Tenant boundaries, or Permissions; each capability remains subject to explicit applicability and authorization.

147. Product/Item Management is an independent Business Module and owns Product Definitions, Product Variants, catalogue attributes/classifications, product/variant identifiers, Trade Packaging Configurations, and catalogue lifecycle. The Product/Item Reference Model is a Shared Domain Model, not a second shared-write Business Module.
148. Product Definition, Product Variant, Product/Item Instance, Product Family/Group/Classification, Trade Packaging Configuration, Product Bundle/Kit, Batch/Lot, Serial Identifier, and Warehouse Handling Unit are distinct concepts and must not be treated as interchangeable hierarchy levels.
149. A Product Definition must support a standard/default Variant where no meaningful variation exists. A transaction or stock record requiring a concrete operational item must resolve to an appropriate Variant or separately governed trade-unit reference; a Variant is not an individual physical occurrence.
150. Product Family/Group and taxonomy membership are optional, purpose-specific classifications. They do not establish a mandatory single-parent Product hierarchy and do not alter CBMS's Business Structure Hierarchy.
151. Product/Item Identifiers are typed and scoped. Product Code, Item Code, SKU, PLU, MPN, supplier/customer codes, GTIN, and other external or industry identifiers are not interchangeable merely because their values look alike. Their issuer, subject level, namespace, purpose, validation, uniqueness scope, provenance, and lifecycle must be explicit.
152. Barcode, QR, RFID, NFC, and other Data Carriers are distinct from the identifier values and data attributes they carry. A scanned value or carrier does not automatically identify a Product or authorize a business transaction.
153. GTIN is a GS1 trade-item identification key and must follow applicable GS1 allocation and validation rules. CBMS must not fabricate or allocate a GS1 identifier without the applicable licence and authority; a GTIN is not mandatory for every CBMS Product or Variant.
154. An identifier subject may have multiple valid identifiers and multiple Data Carriers. Uniqueness is enforced within each identifier type's declared namespace/scope; significant characters and leading zeroes are preserved.
155. Product/Item Management owns catalogue-level Product/Variant identity and product-side tracking characteristics. Inventory Management owns operational stock quantities, stock states, valuation, batch/lot records, and accepted serial/instance traceability; Warehouse Management owns physical placement, Handling Units, and warehouse execution.
156. Batch/Lot identifies a group of units; a serial identifier identifies an individual unit or component within its declared issuer/type/scope. Batch and serial tracking may be used together. One unit may have multiple identifiers, and component/interface identifiers must remain associated with the correct component/interface subject.
157. Quantity-based items do not require a separately persisted Product/Item Instance for every physical unit unless traceability, operational, contractual, or legal requirements require unit-level records. CBMS must not fabricate missing unit identifiers or serial values during import.
158. Trade Packaging Configurations, Units of Measure, Product Variants, and Warehouse Handling Units are distinct. Separately traded packaging levels may require their own identifiers; conversions and stock effects must prevent double-counting physical contents.
159. Product Bundles/Kits must distinguish physical fixed compositions, virtual offers, and configurable/dynamic compositions. Their stock and fulfilment effects remain with the relevant transaction and Inventory contracts; a composition record is not automatically a manufacturing Bill of Materials.
160. Product/Variant identity is not a transaction price, purchase cost, inventory valuation, discount, or tax determination. Each remains owned by the applicable Sales, Purchase, Inventory, Accounting, or GST/Tax domain.
161. Product attributes, variant dimensions, valid combinations, identifier schemes, packaging, and catalogue customizations must be configurable and extensible under explicit authority, applicability, versioning, and permissions. Flexibility must not weaken Stable Core, identifier integrity, historical references, module boundaries, or Tenant Data Isolation.
162. Catalogue publication, sharing, inheritance, local additions, and overrides require explicit governed relationships and authorization. Organization/Distributor/Shop structure and Service Provider association alone do not grant catalogue access or edit authority; no cross-Tenant sharing is implied.
163. Product/Variant changes, identifier retirement, catalogue merges, packaging changes, and replacement/supersession must preserve effective history and must not silently rewrite accepted transactions, stock facts, physical instances, or another business's catalogue.

164. The Price Reference and Price Determination Contract is a Shared Domain Model/contract and does not itself establish a separate Pricing Business Module or a universal authoritative Price Master.
165. Every Price Record has an explicit Price Type, authoritative owner domain, subject, business/applicability scope, INR amount, quantity/UOM/packaging basis where relevant, tax basis where applicable, source/provenance, lifecycle, and effective/recorded times.
166. Price Types with different business meanings—including MRP, RRP/MSRP, Selling Price, Supplier Quotation/Agreement Price, Actual Purchase Price, Landed/Acquisition Cost, and Inventory Valuation—must not be conflated or stored as one ambiguous Original Price field.
167. Product/Item Management owns declared MRP/RRP and other applicable Product/Packaging price declarations; Sales owns selling Price Lists and sales conditions; Purchase owns supplier quotations/agreements and purchase transaction prices; Inventory owns cost formation and valuation; GST/Tax owns tax determination; Accounting owns accounting records and postings.
168. A Price Record must identify whether it applies to a Product, Product Variant, Trade Packaging Configuration, or another expressly permitted subject, and must preserve its quantity and unit/packaging basis.
169. MRP, RRP/MSRP, and actual transaction Selling Price are distinct. MRP applies only where required by applicable law; for covered pre-packaged retail commodities it is declared inclusive of all applicable taxes and the commodity must not be sold above its applicable MRP. Legal applicability/exemptions must not be guessed or generalized to every item.
170. Legally required unit-sale-price declarations, where applicable, are distinct from the actual transaction price and must preserve the declared measurement basis and applicable statutory format/rounding.
171. A Price Tax Basis of Inclusive or Exclusive describes how a price amount is represented. It does not establish GST applicability, HSN/SAC, tax classification, tax rate, Input Tax Credit entitlement, or tax liability; those are GST/Tax responsibilities.
172. Tax-inclusive supply values must be treated under the applicable statutory valuation rules, including CGST Rules Rule 35 where it applies. Price arithmetic does not replace GST valuation law.
173. Sales and Purchase may maintain multiple purpose-specific Price Lists and Price Conditions for businesses, customers, suppliers, contracts, channels, locations, quantities, units/packages, and validity periods where applicable. Price priority, combination, exclusivity, fallback, and conflict resolution must be deterministic and governed.
174. Discounts, promotions, surcharges, rebates, and other adjustments must remain separately represented as governed conditions or transaction adjustments; they must not destructively rewrite the underlying base/list Price Record. GST treatment remains governed by GST/Tax and applicable law.
175. Price Records support Effective Time, Recorded Time, and approval/publication lifecycle where applicable. Scheduled future changes and authorized corrections must preserve old versions and must not silently backdate or rewrite completed transactions.
176. Last Purchase Price and Average Purchase Price are derived references with explicit calculation scope and methodology, not manually maintained authoritative replacements for Purchase transaction facts.
177. Landed/Acquisition Cost and Inventory Valuation are Inventory-owned results/policies and are not automatically equal to supplier invoice price, list price, or MRP.
178. Accepted Sales, POS, and Purchase transactions preserve immutable Price Snapshots with the applicable price/condition versions, unit/quantity basis, discounts/surcharges, tax basis and Tax-domain result references, accepted values, and provenance. Later price changes do not rewrite accepted transactions.
179. Product/Item Declared Price History, Sales Pricing History, Purchase Pricing History, and Inventory Cost and Valuation History are separate domain histories owned by their respective Modules. They are not merged into one mixed Price History record set and do not replace transaction records or the comprehensive Audit Trail.
180. Price changes, approvals, overrides, failures, and access to sensitive price history are captured in the comprehensive Audit Trail independently of each domain's Price History.
181. Cost, margin, supplier terms, and other commercially sensitive price information require explicit purpose-limited permissions and must not be visible to every User who can view or sell a Product.
182. Price List publication, inheritance, sharing, and local override require explicit authority and applicability. Organization/Distributor/Shop structure, Service Provider association, or Distributor–Shop Mapping alone does not grant price access or editing authority; strict Business/Tenant Data Isolation remains mandatory.
183. All authoritative CBMS prices operate in INR only. No Price List, Price Record, override, User preference, or lower-level configuration may introduce a foreign currency or multi-currency business operation.

184. A real-world subject may have multiple distinct aspects, records, and lifecycles. CBMS must separate them into the appropriate authoritative domain models when their business meaning, responsibility, owner, applicability, permissions, validation, history, or configuration needs differ; they must be connected through explicit, typed, versioned references and contracts rather than collapsed into one oversized master or Module.
185. Domain decomposition must be purposeful, not indiscriminate. Cohesive facts with the same business responsibility, owner, lifecycle, and validation may remain together; a separate Module or model must be justified by a real responsibility boundary, not merely by another field or screen.
186. A composed workflow, screen, report, or calculation may combine independently owned domain facts through authorized contracts. It must not transfer ownership, create competing sources of truth, grant shared-write authority, bypass permissions, or weaken Business/Tenant Data Isolation.
187. Product Variant is the normal reference subject for goods-specific price records and HSN/SAC classification assignment. Price records and tax-classification assignments remain separate domain-owned records linked to the Variant; they are not untyped Product fields or evidence that Product/Item Management owns pricing or tax determination.
188. HSN and SAC are distinct classification types for goods and services. An HSN/SAC code is a regulated tax-classification reference, not a Product taxonomy, SKU, GTIN, Product Code, barcode, or GST rate.
189. Every HSN/SAC code assignable to a CBMS goods Variant or service/supply subject, or selectable for CBMS GST Tax Determination, must contain at least six digits. This minimum is non-configurable and non-overridable Stable Core. Codes shorter than six digits are not valid CBMS assignments.
190. The six-digit minimum does not authorize synthetic code creation. Exact full official codes must be preserved; valid longer codes must not be truncated, shortened, padded, or fabricated. A classification that cannot be verified as an official code of at least six digits remains unresolved and must not be guessed or silently substituted.
191. HSN/SAC Registry entries, Product/Service Tax Classification Assignments, GST Rate Applicability Rules, and transaction GST Tax Determinations are distinct records with distinct purposes and owner boundaries. Product/Item Management references the applicable assignment for goods Variants; GST/Tax owns the registry, assignment rules, rate rules, and tax determinations.
192. A GST Rate Applicability Rule is not a permanent property of an HSN/SAC Code or Product Variant. A code or tariff scope may relate to multiple rate rules across effective periods or statutory descriptions/conditions; code-only matching must not replace required description, supply, package, or legal-condition checks.
193. GST Rate Applicability Rules must preserve statutory sources/notifications, rate components, conditions, exclusions, relevant tax treatment, effective dates, recorded dates, versioning, and correction/supersession history. Conflicts or missing facts must produce an explicit exception, not an arbitrary rate selection.
194. Tax Inclusive/Exclusive remains an explicit Price Tax Basis. Purchase price references should normally default to Tax Exclusive, while source documents and accepted purchase transactions must preserve their actual declared basis. Sales prices may be Tax Inclusive or Tax Exclusive. No generic module default may silently change a source-declared basis.
195. GST Tax Determination must evaluate the applicable HSN/SAC assignment, rate-rule version, legally relevant supply/transaction facts, tax timing, and Price Tax Basis. A Product Variant's code reference alone is not a complete tax determination.
196. HSN/SAC Registry History, Product/Service Tax Classification Assignment History, and GST Rate Rule History are separate domain histories. They remain separate from Product, Sales, Purchase, and Inventory price histories, from transaction snapshots, and from the comprehensive Audit Trail.
197. Accepted transactions requiring GST treatment preserve an immutable Tax Determination Snapshot containing the complete code and assignment version, selected rate rule/version and source, applicable conditions, determination context, taxable value, tax components/amounts, and provenance. Subsequent product, classification, rate, or price changes must not rewrite the accepted snapshot.
198. External data, vendor tax tables, Product names, prior transactions, or imported text must not automatically establish or replace an HSN/SAC assignment or GST rate. Authoritative statutory source validation, explicit effective dating, approval where required, and traceable provenance are mandatory.





## 20. Illustrative scenarios

These scenarios explain how the finalized rules work together. They do not create additional authority or ownership rights beyond the rules above.

### 20.1 One owner, multiple independent business architectures

Person A and Person B own Organization A. Distributor D1 and Shop S1 under Organization A have their own independent Owner ID Sets, which may be identical to, overlap with, or differ entirely from Organization A's set; each has separate Ownership Links and Ownership IDs. Person A may also own a different Organization B as a separate Customer Business Architecture with its own independent Owner ID Set. Separate Business Identities and Data Boundaries remain independent even when some Owner IDs are shared.

### 20.2 Organization with multiple Shops

Organization A has Shop S1, Shop S2, and Shop S3 as direct structural children. Each Shop has its own Professional Identity and operational context. Each Shop has its own Professional Identity, independent Owner ID Set, and distinct Ownership Links and Ownership ID records. Its own Legal Identity is optional and must be explicitly associated and validated where applicable. Different or matching ownership does not merge the Shops' Professional Identities or operational records. The Organization's Business Available Authority Scope and each User's assigned scope are determined independently under the applicable authority rules, never from Ownership.

### 20.3 Organization, Distributor, and mapped Shop in another Organization

Organization A has Distributor D1 and Shop S1 as direct structural children. Organization A, D1, and S1 each have independent Owner ID Sets, with separate Ownership Links and Ownership IDs for each Business Identity. Organization B has Shop S2 under its own Customer Business Architecture and its own independent Owner ID Set. D1 and S2 may establish a Distributor–Shop Mapping when an authorized Recipient accepts an eligible Pending Request. The Mapping does not make S2 a structural child of D1 or Organization A, does not change either Organization's independent Ownership, and does not merge the businesses' data boundaries. Neither D1 nor S2 needs to select, know, or disclose the other party's Parent Organization to establish the Mapping. Any authority eligibility beyond the expressly permitted Mapping interaction must be established under the existing Main Portal-governed Authority Scope rules.

The Organization's direct structural relationship with Shop S1 is independent of the Distributor–Shop Mapping. The Mapping itself does not enlarge either party's authority scope.

### 20.4 Selective User scope within one business

Organization A's Business Available Authority Scope includes Distributor D1 and Shops S1, S2, and S3. User U1 is assigned only S1; User U2 is assigned D1 and S2; User U3 is explicitly assigned the full available scope. Their Organization-level association does not automatically give them identical access. Each User's effective access is further limited by that User's Permissions and applicable approvals.

### 20.5 Owner identity is not a User account

Person A is linked as an Owner to Organization A and Shop A through separate Ownership Links; their Owner ID Sets are independent and may differ. This does not automatically create a login account or grant operational access. If Person A uses CBMS, a valid Organization-scoped User Account, User–Business association, User Assigned Authority Scope, and Permissions are still required.

### 20.6 Sub-Portal serving an Organization and related business network

Sub-Portal A serves Organization A and the relevant associated Distributor and Shop entities within its authorized domain. Its service-provider authority scope covers those associated businesses under Main Portal governance. This does not make Sub-Portal A their owner or grant every Sub-Portal User unrestricted access to every record.

### 20.7 Different approval rules for the same action

Within one Organization, the same action may require approval for Role A, may not require approval for Role B, and may have a separate user-specific approval rule for User C. The Organization configures these rules within the governing limits. The initiating User must still possess the action Permission and the assigned scope for the target entity.

### 20.8 Configuration override for one business only

Main Portal establishes a default setting. Organization A has explicit permission to override it and sets a permitted value within the system-defined range. Organization B has no override permission and continues to use the applicable higher-level value. Organization A's change does not silently change Organization B.

### 20.9 Service Provider migration

Organization A moves from Sub-Portal A to Sub-Portal B under Main Portal governance. Its Business Identity, ownership, internal structure, data rights and valid historical relationships remain intact. The Service Provider relationship changes, current Provider access is revalidated and applicable commercial continuity, capacity cutover and financial provenance follow §14.10-A.

### 20.10 GST Registration Assignment at different CBMS levels

The GST Registration Assignment capability is not limited to Distributor–Shop relationships. Subject to legal eligibility and Main Portal policy, a GST Registration may be associated with the legal person/context operating Main Portal, a Sub-Portal service provider, an Organization, a Distributor, a Shop, or another enabled CBMS entity/context. The GST Registration always belongs to the actual registered taxpayer. The CBMS association identifies an eligible operational or transaction context; it does not change the taxpayer or permit an unrelated entity to use that GSTIN. No Owner ID, Business Structure, service-provider relationship, or other Mapping automatically establishes GSTIN eligibility.

### 20.11 Domain History and Audit Trail are separate

When a GSTIN is changed, GST Registration History records only the GST Registration-domain change, including previous and new registration/assignment, effective date, recorded date, reason, actor, and approver where applicable. A User ID change is not inserted into GST Registration History. The User ID change and GSTIN change may both appear as separate events in the comprehensive Audit Trail, in chronological order. Authorized business Users may view GST Registration History without being permitted to view Audit Trail.

### 20.12 Distributor–Shop Mapping request and Recipient acceptance

Shop S1 and Distributor D1 are existing eligible entities under their respective Parent Organizations. Either party may initiate a Pending Mapping Request for the other. The authorized Recipient may accept or reject it; successful Recipient Acceptance directly establishes the Active Mapping. No party needs to select, know, or disclose the other party's Parent Organization, and no additional Initiator confirmation or Mapping-specific code verification is required.

Neither party needs to select, know, or disclose the other party's Parent Organization. Once Active, the Mapping enables only the business transactions and necessary information exchange authorized for its Mapping Type; it does not change either party's ownership, structural membership, Parent Organization, or independent data boundary.

### 20.13 Parent Organization deactivation and exact child restoration

Organization A has Shop S1, Shop S2, and Distributor D1. Before Organization A is deactivated, S1 is already Deactivated, while S2 and D1 are Active. Organization A's deactivation operation captures a Lifecycle Operation Snapshot. S1 remains Deactivated and is recorded as unchanged by that operation. S2 and D1 are changed to Deactivated by the Parent-Caused Cascade. Any existing Active Distributor–Shop Mappings involving S2 or D1 are also changed to Deactivated, with their prior states captured. Pending Requests retain Pending status and original expiry; final Rejected, Withdrawn, Expired, and Terminated records remain unchanged.

When Organization A is later reactivated, CBMS restores only the child entities changed by that exact deactivation operation, subject to current causation and version checks. S2 and D1 return to their recorded pre-operation states. S1 remains Deactivated because it was already Deactivated before the Parent operation. Mapping history and independent decisions are preserved. Each affected Deactivated Mapping is evaluated under §12.6; both endpoints must currently be Active and eligible before automatic reactivation. A Mapping already Deactivated is not blindly restored from the snapshot. A cross-Organization counterparty remains operational; only the affected Mapping relationship changes.

### 20.14 Child Deactivation does not affect its Parent or siblings

Organization A has Distributor D1, Shop S1, and Shop S2. Deactivating Shop S1 changes only S1 and the Distributor–Shop Mappings involving S1. Organization A, D1, and S2 remain in their existing states. A different Mapping between D1 and S2 is unaffected. Reactivating S1 triggers evaluation of its affected Deactivated Mappings under §12.6, with current eligibility of both endpoints and causation/version safeguards; it never revives a terminal Mapping or overwrites a later independent decision.

### 20.15 Subscription suspension does not deactivate a Business Entity

Organization A has an Active Customer Subscription with Organization-wide Coverage, including its eligible structural Shop S1 (§14.3). The Subscription enters Grace Period and is later Suspended under its billing policy. Organization A and S1 retain their Business Entity lifecycle states; they are not automatically Suspended, Deactivated, or Closed. The applicable Entitlements become unavailable or restricted as defined by the Subscription policy. User Accounts, ownership, Business Structure, and historical business data remain separate and intact.

### 20.16 One natural person with two Organization-specific User Accounts

A natural person works for Organization A and Organization B. Organization A provisions User Account UA with its own mandatory Email address, credentials and portal-wide unique User Code. Organization B independently provisions User Account UB with a different Email address, credentials and User Code. Email verification follows §15.11.3. Mobile registration is optional; where provided, each account has a separate registered and appropriately verified Mobile Number. UA belongs only to Organization A's Customer Business Architecture; UB belongs only to Organization B's Customer Business Architecture. Neither account can be used to access the other Organization. Terminating UA does not terminate UB.

### 20.17 Organization-configured initial credential methods

Organization A configures OTP Password Setup. A new User Account under Organization A completes OTP verification using an enabled verified channel and sets a permanent password inside the CBMS application. Organization B configures Both Required. Its new User must successfully complete both the Email Temporary Password bootstrap process and the OTP verification process before normal account use is enabled. Neither process sends a URL or link. If a Temporary Password password-change save attempt fails, the Temporary Password remains valid only for the restricted password-establishment process until success, expiry, or revocation.

### 20.18 Immutable portal-wide User Code

Two separate User Accounts are provisioned for the same natural person in two different Organizations. The system allocates two different six-character User Codes, each having two uppercase English letters followed by four digits. Both codes are globally unique across CBMS, are generated by the system, are read-only and immutable, and are never reused. The User Code identifies an account; it is not a secret or a Permission.

### 20.19 India-only Global Business Settings and separate governance paths

Main Portal establishes the permanent English-only application UI, permanent English default and preferred communication language, and INR-only and IST-only platform boundaries. Explicitly approved non-English communication-template variants may be selected only for eligible purposes and do not create a User language preference. Organization A receives service through Sub-Portal SP1, but SP1's delegated service-provider settings do not make SP1 the structural parent of Organization A or permit SP1 to override Organization A's business settings. Organization A establishes its permitted business-calendar and working-day defaults; its Distributor D1 and Shop S1 inherit those defaults unless an explicit Permission allows a context-specific override. Accounting and Human Resource Management and Payroll Management continue to own their respective authoritative financial-year, statutory, payroll, and domain-calendar rules.


## 21. Documentation governance

**Development sequencing:** The [CBMS Greenfield Foundation Development Roadmap](../../Development/Architecture/CBMS-Greenfield-Development-Roadmap.md) is the sole approved sequence. G0 is a readiness gate; GF-01–GF-11 and their 48 work packages govern dependency order, staged exposure and cumulative acceptance. All approved business concepts, Group 14 gates and supplementary specifications remain binding. Use the [single development-status register](../../Development/Backlog/authorization-development-backlog.md). Application development and deployment require separate authorization.

### 21.1 Documentation completeness

Project documentation must be sufficiently precise that a reader can understand each included concept without relying on undocumented assumptions. As applicable, definitions, purpose, scope, ownership, authority, constraints, relationships, behaviour, exceptions, and examples must be stated explicitly.

### 21.2 No unresolved matters in the master decision record

The master decision record contains finalized decisions only. An unresolved matter must be discussed and explicitly finalized before it is added. It must not be represented as a decision, and it must not be silently filled by an AI recommendation or an assumed technical convention.

### 21.3 Final current documentation and mandatory records

Keep current approved rules and current implementation/verification status only. Do not maintain project discussion chronology, superseded proposals, obsolete workstream evidence or separate decision-history files in the active project tree. This does not alter mandatory business Domain History, Audit Trail, retention, preservation, or current independent verification requirements. Do not rewrite published Git history without separate explicit authorization.

### 21.4 Downstream documentation consistency

Every later project document must:

- Use the canonical definitions in this master document.
- Preserve the ownership, authority-scope, permission, configuration, approval, and isolation distinctions.
- Apply the architecture-wide design doctrine: evaluate scalability, configurability, extensibility, customization, override capability, and applicability.
- Treat Data Isolation and Business Structure Hierarchy and Structural Integrity as strict, non-overridable Stable Core constraints.
- Identify the master decisions on which it depends.
- Avoid introducing contradictory or broader rights by implication.
- Be updated when a governing master decision changes.

### 21.5 Change control

A proposed change is not final merely because it has been suggested or documented in a discussion. The project owner must explicitly approve it. After approval, the master source of truth is updated first, and dependent documents are reconciled.

---

## 22. Technical and statutory references

These references support the current domain boundaries. They do not override approved CBMS rules or establish current provider, implementation or statutory qualification. Validate applicable official requirements and exact versions before authorized implementation.

Official GST references consulted for the legal architecture boundary:

- [CGST Act, Section 25 — CBIC Tax Information Portal](https://taxinformation.cbic.gov.in/content-page/explore-act/1000294/1000001).
- [CBIC consolidated CGST Rules, including Rule 11 amendment for multiple places of business](https://cbic-gst.gov.in/pdf/amended-01012022-CGST-Rules-2017-Part-A.pdf).
- [GST Portal Manual — Search Taxpayer using GSTIN/UIN](https://tutorial.gst.gov.in/userguide/taxpayersdashboard/Search_Taxpayer_manual.htm).
- [GST Portal Manual — Apply for Registration](https://tutorial.gst.gov.in/userguide/registration/Apply_for_Registration_Normal_Taxpayer.htm).

These references support the logical architecture boundaries. Current law and official GST Portal procedures must be rechecked before implementation.


Official accounting and interoperability references consulted for Section 6C:

- [India Code — Companies Act, 2013, Section 128 (Books of Account)](https://www.indiacode.nic.in/bitstream/123456789/2114/5/A2013-18.pdf?v=20260611082938): Section 128 states that companies must keep books on accrual basis and according to the double-entry system; this company-specific statutory requirement must not be generalized to every business type.
- [India Code — Companies Act, 2013, Section 129 (Financial Statements)](https://www.indiacode.nic.in/bitstream/123456789/2114/5/A2013-18.pdf?v=20260611082938): financial statement requirements and applicable notified standards for companies.
- [Ministry of Corporate Affairs — Companies (Accounting Standards) Rules, 2021](https://www.mca.gov.in/bin/dms/getdocument?mds=RKk43Bmg99ksfV0bUGr6XA%253D%253D&type=open): official notified Accounting Standards rules for the classes of companies to which they apply.
- [ICAI — Accounting Standards as on 1 April 2025](https://www.icai.org/post/accounting-standards-as): professional reference for Accounting Standards; applicability must be checked against the relevant entity and current law.
- [ICAI — Compendium of Indian Accounting Standards 2025–2026](https://www.icai.org/post/compendium-of-indian-accounting-standards): reference to Ind AS and amendments included in the cited compendium.
- [TallyHelp — Import Data from JSON or XML into TallyPrime](https://help.tallysolutions.com/import-data-from-xml-or-json/): current release-specific import formats and the distinction between Masters and Transactions.
- [TallyHelp — Export Data in TallyPrime](https://help.tallysolutions.com/export-data-in-tally/): structured and human-readable export capabilities.
- [TallyHelp — Import Data FAQ](https://help.tallysolutions.com/import-data-faq/): full-data exchange workflows and Masters-before-Transactions guidance.

The Tally references above are retained only as optional connector references for verifying documented import/export capabilities and format/version behaviour when a Tally exchange is actually required. They are not sources for CBMS's canonical Accounting concepts, business rules, inventory model, warehouse model, or product architecture. Accounting standards, legal applicability, statutory retention, and external exchange-format compatibility must be revalidated against current authoritative sources before implementation or compliance use.

Official references consulted for Business Module separation, warehouse structure, and interoperability in Sections 6D–6E:

- [Microsoft Learn — Warehouse management overview](https://learn.microsoft.com/en-us/dynamics365/supply-chain/warehousing/warehouse-management-overview): distinguishes Warehouse Management processes from lighter Inventory Management capabilities and describes facility movement, location-level tracking, and warehouse work.
- [Microsoft Learn — Warehouse configuration overview](https://learn.microsoft.com/en-gb/dynamics365/supply-chain/warehousing/warehouse-configuration): describes configurable warehouse layout, zones, and location levels including aisle, rack, shelf, and bin.
- [SAP Help — Warehouse Structure in the Warehouse Management System](https://help.sap.com/docs/SAP_S4HANA_ON-PREMISE/b2dee5e83e2446149294f9860a7c08f0/008bbd534f22b44ce10000000a174cb4.html?locale=en-US): describes warehouse hierarchy and storage types/sections/bins.
- [SAP Help — Storage Type](https://help.sap.com/docs/SAP_S4HANA_ON-PREMISE/b2dee5e83e2446149294f9860a7c08f0/f78abd534f22b44ce10000000a174cb4.html): explains physical/logical storage areas and their relationship with storage bins.
- [SAP Help — Storage Bin](https://help.sap.com/docs/SAP_S4HANA_ON-PREMISE/9905622a5c1f49ba84e9076fc83a9c2c/c5dd5c540fe1033de10000000a441470.html): defines storage bins as independently identifiable storage positions.
- [OpenAPI Specification 3.2.1](https://spec.openapis.org/oas/v3.2.1.html): standard description of HTTP API interfaces; referenced as a possible interoperability contract standard, not a mandated implementation.
- [AsyncAPI Documentation](https://www.asyncapi.com/docs): standard description of message-driven/event-driven API interfaces; referenced as a possible contract standard, not a mandated event platform.
- [CloudEvents Specification](https://github.com/cloudevents/spec): vendor-neutral event data format and metadata for interoperability across services, platforms, and systems.
- [GS1 EPCIS / CBV Standards Repository](https://ref.gs1.org/standards/): EPCIS enables applications to share visibility event data within and across enterprises; relevant where supply-chain traceability use cases justify it, not a universal mandatory standard.
- [IETF RFC 8252 — OAuth 2.0 for Native Apps](https://www.rfc-editor.org/rfc/rfc8252.html): best current practice for native application authorization using an external user-agent.
- [IETF RFC 9700 — Best Current Practice for OAuth 2.0 Security](https://www.rfc-editor.org/rfc/rfc9700.html): current OAuth security recommendations, including PKCE and redirect protection.
- [OpenID Connect Core 1.0](https://openid.net/specs/openid-connect-core-1_0.html): identity layer on OAuth 2.0 for interoperable user authentication.
- [Microsoft Learn — Principle of least privilege](https://learn.microsoft.com/en-us/entra/id-governance/scenarios/least-privileged): supports minimum necessary access for users, applications, and agents; referenced as a security design principle rather than a required vendor product.

These references inform logical boundaries and interoperable contracts. They do not mandate Microsoft Dynamics, SAP, Tally, GS1, OAuth/OIDC, or a particular deployment design. Exact protocol profiles, product versions, legal requirements, and device integration methods must be validated during the authorized technical design stage.

Official references consulted for Product/Item Management, product identity, variants, identifiers, and barcodes in Section 6F:

- [GS1 General Specifications, Release 26.0 (ratified January 2026)](https://ref.gs1.org/standards/genspecs/): current GS1 reference for trade-item identification, GTIN allocation, identification levels, packaging/trade-item groupings, serialisation, identifier attributes, Application Identifiers, and supported GS1 data carriers.
- [GS1 General Specifications archive](https://ref.gs1.org/standards/genspecs/archive): official release history; the January 2026 Release 26.0.0 is the latest published consolidated edition consulted for this baseline.
- [GS1 General Specifications Change Notifications](https://ref.gs1.org/standards/genspecs/gscn/): official registry of ratified changes; as of the 19 November 2026 baseline, it lists ratified changes for the planned Version 27.0, which must be distinguished from the currently published Version 26.0.0.
- [GS1 Global Product Classification (GPC)](https://ref.gs1.org/standards/gpc/): an optional external product-classification vocabulary that may be mapped through a governed taxonomy profile; it does not mandate one CBMS product hierarchy or replace business-specific classifications.
- [GS1 — Who is responsible for numbering trade items?](https://support.gs1.org/support/solutions/articles/43000734414-who-is-responsible-for-numbering-trade-items-): GS1 guidance on the usual GTIN allocator (the brand owner) and the role of an assigned GS1 Company Prefix and applicable exceptions.
- [GS1 Application Identifiers](https://ref.gs1.org/ai/): official searchable reference for identifiers that define the meaning and format of data attributes encoded in GS1 barcodes and EPC/RFID tags.
- [GS1 — Why should I use GS1 Application Identifiers in a barcode?](https://support.gs1.org/support/solutions/articles/43000734173-why-should-i-use-the-gs1-application-identifiers-in-a-barcode/): explains how GS1 AIs distinguish identification keys from attributes such as serial, batch/lot, and expiry data, and how these data may be represented through supported GS1 symbols.
- [GS1 — Are all barcodes the same?](https://support.gs1.org/support/solutions/articles/43000734155-are-all-barcodes-the-same-): explains differences between barcode symbologies, data capacities, and GS1-specific data conventions.
- [Microsoft Learn — Product dimensions](https://learn.microsoft.com/en-us/dynamics365/supply-chain/pim/product-dimensions): a product-management implementation example of configurable variant dimensions, dimension groups, valid combinations, and product variants. It is a comparative reference, not a CBMS implementation mandate.

These sources support the distinction between an identified trade item, its variants and attributes, identifier values, and the data carrier that transports those values. They do not require CBMS to adopt GS1 identifiers for every item, reproduce Microsoft Dynamics concepts, or use a vendor-specific Product Master. CBMS's canonical model and applicability rules remain governed by this document; standards are applied where the relevant business, trade, regulatory, or interoperability use case justifies them.


Official references consulted for Pricing, MRP, and tax-basis boundaries in Section 6G:

- [Department of Consumer Affairs — Legal Metrology (Packaged Commodities) Rules and amendments](https://consumeraffairs.nic.in/acts-and-rules/legal-metrology): official legal-metrology rules and amendments; current applicability, package classes, declarations, and exemptions must be validated against the effective legal text before implementation.
- [Department of Consumer Affairs — Legal Metrology FAQs](https://consumeraffairs.nic.in/sites/default/files/file-uploads/latestnews/LM_FAQs.pdf): official guidance explaining MRP inclusive of all taxes, prohibition on retail sale above applicable MRP, unit-sale-price declarations, and related packaged-commodity questions. Guidance must be read with the effective Rules and amendments.
- [Government of India — Legal Metrology (Packaged Commodities) Amendment Rules, 2021](https://upload.indiacode.nic.in/showfile?actid=AC_PB_82_942_00004_00004_1550217305600&filename=the_legal_metrology_%28packaged_commodities%29_rules%2C2011_with_amendments.pdf&type=rule): official amendment text relevant to packaged-commodity declarations and rule changes.
- [Department of Consumer Affairs — Legal Metrology (Packaged Commodities) Amendment Rules, 2022, G.S.R. 226(E)](https://consumeraffairs.nic.in/sites/default/files/uploads/legal-metrology-acts-rules/GSR226.pdf): official amendment text for unit-sale-price declaration requirements and related rule changes.
- [CBIC — Central Goods and Services Tax Act, 2017, Section 15](https://cbic-gst.gov.in/hindi/CGST-bill-e.html): official statutory basis for transaction value and treatment of specified inclusions and discounts. Current amendments and applicable rules must be checked when used.
- [CBIC — Central Goods and Services Tax Rules, 2017, Rule 35](https://cbic-gst.gov.in/pdf/01012022-CGST-Rules-2017-amended_Part-A.pdf): official method for determining the tax component where a supply value is inclusive of the applicable integrated, central, State, or Union Territory tax.

These sources support the separation of declared MRP, transaction selling price, unit-sale-price declaration, GST-inclusive/exclusive price basis, and statutory tax valuation. They do not establish CBMS's future HSN/SAC or GST-rate model. GST/Tax remains the authoritative owner of tax determination; legal rates, classifications, package applicability, and statutory amendments must be revalidated against official current sources before implementation or compliance use.



Official references consulted for HSN/SAC classification, GST rate schedules, and tax-rule versioning in Section 6H:

- [CBIC — GST Goods and Services Rates](https://cbic-gst.gov.in/hindi/gst-goods-services-rates.html): official schedules list tariff/classification scopes together with goods/service descriptions, conditions, CGST, SGST/UTGST, IGST, and cess components. The schedule demonstrates why a bare HSN/SAC-to-one-rate lookup is insufficient; the relevant description and statutory conditions must also be considered.
- [CBIC — Central Tax (Rate) Notifications](https://cbic-gst.gov.in/hindi/central-tax-rate.html) and [CBIC Tax Information Portal — Notifications](https://taxinformation.cbic.gov.in/): official notification repositories used to source rate changes and their effective dates. For example, Notification No. 01/2026-Central Tax (Rate), dated 30 April 2026, amended tariff-code entries and took effect from 1 May 2026; this illustrates the need for effective-dated, source-linked rate-rule versions.
- [GSTN — Advisory on HSN and GSTR-1 Filing, 24 August 2021](https://tutorial.gst.gov.in/downloads/news/advisoryonhsnandgstr1.pdf): the advisory described then-applicable reporting digit requirements by aggregate turnover and explicitly warned against truncating a valid eight-digit HSN to six digits when the truncated value is not an independently valid tariff code. Its reporting thresholds are historical guidance and must not be represented as a current universal legal rule; current filing/e-invoice/e-way bill requirements must be verified before implementation.
- [GST Portal — Search HSN/SAC](https://services.gst.gov.in/services/searchhsnsac): official GSTN lookup facility for validating available HSN/SAC code descriptions and references.

These sources support the architecture's separation of code classification, product/service assignment, rate applicability, transaction-specific tax determination, effective-date versioning, and source provenance. They do not establish that every HSN/SAC code has one permanent rate, do not replace the effective statutory notification or applicable GST law, and do not make the CBMS six-digit minimum a universal statutory minimum. Current law, notifications, code directories, portal validation, and reporting obligations must be rechecked from official sources before implementation or compliance use.

Official technical references consulted for security and SaaS architecture boundaries:

- [NIST SP 800-63B-4 — Authentication and Authenticator Management](https://csrc.nist.gov/pubs/sp/800/63/B/4/final): authenticator lifecycle, OTP handling, replay resistance, and session considerations.
- [NIST SP 800-63B-4 — Authenticator technical requirements](https://pages.nist.gov/800-63-4/sp800-63b/authenticators/): OTP single-use, validity windows, rate limiting, and secure handling.
- [OWASP Forgot Password Cheat Sheet](https://cheatsheetseries.owasp.org/cheatsheets/Forgot_Password_Cheat_Sheet.html): secure recovery identifiers, restricted recovery process, and password-reset security.
- [OWASP Multifactor Authentication Cheat Sheet](https://cheatsheetseries.owasp.org/cheatsheets/Multifactor_Authentication_Cheat_Sheet.html): OTP lifetime, single-use, attempt limits, and storage.
- [OWASP Password Storage Cheat Sheet](https://cheatsheetseries.owasp.org/cheatsheets/Password_Storage_Cheat_Sheet.html): adaptive password hashing and secure password storage.
- [OWASP Session Management Cheat Sheet](https://cheatsheetseries.owasp.org/cheatsheets/Session_Management_Cheat_Sheet.html): session renewal and invalidation after security-sensitive changes.
- [AWS SaaS Lens — Tenant Onboarding](https://docs.aws.amazon.com/wellarchitected/latest/saas-lens/tenant-onboarding.html), [Tenant Isolation](https://docs.aws.amazon.com/wellarchitected/latest/saas-lens/tenant-isolation.html), and [Identity and Access Management](https://docs.aws.amazon.com/wellarchitected/latest/saas-lens/identity-and-access-management.html): tenant lifecycle orchestration, isolation, and tenant-bound identity.
- [Stripe Billing — Subscription API and lifecycle](https://docs.stripe.com/api/subscriptions): a vendor example of subscription states, billing behaviour, and effective subscription changes. Stripe is a research reference, not a required CBMS provider.

These references inform security and implementation considerations but do not override CBMS's explicitly approved business rules. In particular, CBMS's no-URL rule and its Organization-configurable initial credential methods are project-specific decisions. Technical implementations must follow the approved CBMS rules while applying appropriate compensating security controls.
---

**End of authoritative finalized baseline.**