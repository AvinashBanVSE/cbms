# CBMS — Group 10: Sensitive Data Classification and Protection

**Status:** Partial reconstructed approved semantic baseline; complete 456-rule corpus not certified.  
**Scope:** Formal Group-wise Concept Review beginning 2 December 2026.  
**Authority:** Recovered formal-review approval memory. Group 10 was conceptually accepted; that is distinct from verification of every recovered rule and implementation acceptance.

**Handoff status (5 December 2026):** Approved concepts are represented to the extent supported by the source-coverage statement in this file. For the status and limits of this 15-document review package, see [Group 14 — Documentary handoff boundary](14-Development-Standards-and-Final-Acceptance.md#documentary-handoff-boundary). This reference does not replace the existing repository SSOT or authorize new concepts or application development.

## 1. Classification and Permission Category

- Normal/Sensitive data classification and Normal/Sensitive Permission Category are independent dimensions. A Permission Category does not alone determine classification of all fields or grant access to protected data.
- The development-controlled classification establishes the minimum applicable protection. Authorized customer configuration may strengthen protection, not reduce a required minimum.
- Classification and protection apply to the actual resource, record, field, operation and context. Do not derive protection solely from a UI label or Permission name.
- A user cannot obtain clearance automatically through Ownership, Mapping, role designation, commercial entitlement, or the mere grant of a Sensitive Permission.

## 2. Clearance and effective protection

- Clearance is an independent governed authorization boundary for protected data. It must be valid for the actual applicable access, target and operation; it is not a grant of the underlying operation Permission.
- Evaluate applicable grants as their approved complete bounded combinations. Do not construct an unauthorized grant by combining individual dimensions from separate incomplete grants. An eligible complete grant may contribute its approved coverage; no Cartesian privilege expansion.
- Respect development-defined non-disclosable security material; ordinary clearance or configuration cannot make it available where disclosure is prohibited.
- Apply current eligibility and applicable authorization, validity, scope and independent restrictions on every relevant path. Do not assume an approval, delegation or entitlement independently establishes clearance.

## 3. Fixed and dynamic scope

The recovered conversation memory identifies Fixed and Dynamic selectors as part of the Clearance architecture. A fixed selection does not silently expand because new eligible objects appear. Dynamic coverage must be explicitly authorized and bounded; it cannot exceed the approved grant ceiling or independent current authorization. Exact selector names and eligibility matrices require original-source recovery before treating a complete selector catalogue as certified.

## 4. Read and write protection

- Protect both reads and writes independently; access to read a field is not authority to modify it and vice versa.
- For a read response with optional inaccessible information, omit the inaccessible field under the applicable protection rule rather than disclose it. If protected information is required for the authorized operation and cannot lawfully be supplied, fail closed rather than silently produce an invalid or unauthorized result.
- Apply protections before serialization and through backend-authoritative enforcement. UI hiding alone is not a security boundary.
- Enforce protected writes through every applicable mutation path. Do not allow an indirect or alternate path to defeat required authorization/clearance.

## 5. Indirect disclosure and alternate paths

- Protection applies across applicable clients, APIs, background jobs, exports/downloads, logs, caches, queries and other alternate access paths.
- Prevent disclosure through derived values, inference and other indirect access when that would reveal protected information outside approved boundaries.
- Do not treat a cached result, generated export or delayed job as permanent authority to disclose information. Current applicable authorization and data protection rules remain relevant.
- Preserve appropriate security audit without turning logs or error output into unauthorized data disclosures.

### Error disclosure boundary

Errors, rejected requests and validation responses are data disclosures and are subject to the same current account, context, record, field, purpose, clearance and non-disclosable-material protections as successful responses. This applies to Normal and Sensitive data; neither category implies public access. Backend and other server-side boundaries must remove prohibited content before serialization. UI redaction is additional protection only. Unknown or unclassified error metadata is not automatically Normal or publishable.

Protect the fact of existence, identity, state, relationship, count, policy condition and any derived or indirect signal where the recipient cannot receive that fact. Compare observable status, body, headers, redirects, sizes, timing and other externally visible behavior for protected-equivalent cases; mitigate practical inference paths without changing approved business outcomes, authorization, rate limits, expiry or required accountability. Independently authorized users may receive only necessary, safe, actionable information within their existing disclosure rights. A support reference or error code cannot grant access to protected diagnostics.

The single detailed engineering and verification contract is [Group 14 — Secure Error Disclosure Contract](14-Development-Standards-and-Final-Acceptance.md#secure-error-disclosure-contract). Apply it to every relevant Foundation operation and future authorized module. No third classification, new clearance grant, lifecycle, or business operation is introduced.

## 6. Clearance lifecycle and restoration

The formal-review approval record gives an aggregate of **five Clearance states and eight non-self transitions**. The precise approved state definitions and complete transition list were not retrieved directly from the approval conversations. No transition is invented here.

Restoration must require the approved Restoration Review, independent of whether a human approval workflow is configured. A review is not automatically a universal mandatory human approval. Evaluate only affected boundaries, current eligible authority and applicable safeguards; do not restore unrelated or terminal grants by implication.

## 7. Cross-group acceptance focus

Check protection independently of Permission Category, accurate classification, non-disclosable material, complete grant matching without partial-dimension composition, read omission/fail-closed behavior, protected writes, exports, caches/jobs, indirect disclosure, and applicable restoration. Authorization, Scope, Delegation, Direct Deny, Approval and Entitlement do not supersede field protection. The original integrated acceptance inventory contains **50 scenarios**; runtime acceptance is not established.

### Backend architecture integration

Data Protection remains an independent logical responsibility. Authoritative query scope, field disclosure, counts, reports, exports and safe error translation apply across all entry paths. Public contracts, database roles or RLS do not confer clearance or replace current disclosure checks. Apply the existing ED contract without reduction; no change to classification, clearance or non-disclosable material rules. Apply [Group 14 — Approved Backend Architecture Contract](14-Development-Standards-and-Final-Acceptance.md#approved-backend-architecture-contract) (including applicable BA.R and BA.S references). This is an implementation boundary, not a new business rule, lifecycle or permission.

### Domain and White Label integration

Public brand rendering exposes only registered safe presentation fields. Domain proof material, protected credentials, provider secrets and security diagnostics remain independently classified and purpose-limited under current field/data contracts; a verified hostname or branding entitlement does not grant Clearance. See [Domain and White Label Governance, §§4,5,7](../Master/CBMS-Domain-and-White-Label-Governance.md).


---
**Source coverage note:** Conversation retrieval confirmed the conceptual acceptance and aggregate 456 rules, five states/eight transitions, and 50 scenarios; the full original numbered rule and scenario texts, exact state matrix, classification/clearance selectors and write-mode matrices were not returned. This is not a complete Group 10 rulebook. Reconciliation reports are not independent proof of approval and have not been used to fill the missing approval texts.
