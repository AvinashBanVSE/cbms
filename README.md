# Centralized Business Management System (CBMS)

**Official product name:** Centralized Business Management System  
**Official abbreviation:** CBMS  
**Official domain:** `cbmsys.in`

CBMS is an India-only, multi-tenant B2B SaaS Foundation. Approved project requirements and architecture are indexed in [`Documentation/README.md`](Documentation/README.md). Normative documentation is authoritative; implementation and verification evidence do not replace approved requirements.

## Approved architecture

- Laravel 13 API-only backend.
- Laravel-native, domain-oriented Modular Monolith.
- PostgreSQL as the authoritative relational database.
- Next.js and TypeScript frontend, with the approved AdminCN/shadcn direction at its separately authorized implementation stage.
- Centralized authorization, tenant isolation, Secure Error Disclosure, auditability, and Foundation-first delivery.

## Current status: pre-development environment

Application business development has not started. The current `backend/` directory is an initial Laravel 13 API-only scaffold, not a completed CBMS application. It currently provides framework configuration, a JSON API bootstrap, a health route, default framework migrations, and a health test. No portal installation, owner-account workflow, browser sign-in, service catalogue, subscription workflow, or other business feature is claimed by this README.

The seven qualified project skills are preserved under `.agents/skills/`. Their qualification, provenance, integrity, and recovery evidence is recorded under `Documentation/Verification/`. Optional MCP, plugin, hook, and sub-agent integrations remain deferred.

## Local prerequisites

- PHP 8.3 or later; the verified local runtime is PHP 8.4.27.
- Composer; the verified local version is 2.8.8.
- Laravel Framework 13.45.0 is installed in the current backend lockfile/vendor environment.
- Larastan 3.16.0 and PHPStan 2.4.0 are installed as development-only dependencies and qualified with the canonical `backend/phpstan.neon.dist` configuration.
- PHPUnit 12.5.47 and Pint 1.32.3 are installed. PCOV is required for coverage but is not available in the current PHP runtime; its installation requires owner-assisted runtime administration.
- PostgreSQL is the approved database technology. PHP PostgreSQL extensions and client tools are available, but an approved server/database identity must be independently established before database operations or migrations.
- Node.js is available locally for future frontend work, but no frontend has been initialized in this phase.

Use `backend/.env.example` as the safe configuration template. Keep actual environment files and credentials local and never commit them. Preserve `backend/composer.lock` for reproducibility. Do not run setup, migration, seeding, dependency installation, or application development commands without the applicable authorized task.

## Verification boundary

The current scaffold-level health test is not CBMS Foundation acceptance. Future acceptance must use the approved PostgreSQL, security, concurrency, coverage, traceability, frontend, browser, accessibility, recovery, and integrated gates documented in the normative requirements.
