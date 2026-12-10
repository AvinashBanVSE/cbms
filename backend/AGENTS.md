# CBMS Backend Agent Adapter

The repository-wide `AGENTS.md` and `Instructions.md` are authoritative. Read them first, then read `Documentation/README.md` and the applicable approved requirements. This file is a scoped navigation adapter for work under `backend/`; it does not override root governance or authorize application development.

## Backend environment

The backend is a Laravel 13 API-only scaffold. Verify the installed PHP and Composer versions before version-sensitive work:

```sh
php -v
composer -V
php artisan --version
```

Use the existing `composer.lock` and `.env.example`. Do not install, update, remove, or publish dependencies without explicit task authority. Do not run `composer` scripts, Artisan setup, migrations, seeders, cache-clearing commands, or database operations unless the task explicitly authorizes their side effects and the environment is identified as an isolated development context.

## Development boundary

Do not install Laravel Boost into the CBMS backend. The qualified Laravel skills are already available under the repository `.agents/skills/` tree. Do not initialize the frontend, add MCP/plugin/hook integrations, or implement CBMS business functionality under a preparation-only task.

For authorized backend implementation, follow the approved Laravel 13 API-only, PostgreSQL, domain-oriented Modular Monolith, centralized authorization, tenant-isolation, Secure Error Disclosure, testing, coverage, and recovery requirements. Verify version-sensitive Laravel behavior against official Laravel documentation and inspect relevant source, consumers, and tests before changing files.

## Pre-publication checks

In a qualified isolated environment with dependencies installed from `composer.lock`, run `bash tools/prepublish.sh --static` before committing: it audits locked dependencies, applies Pint, then checks Pint and PHPStan with the existing Composer commands. Inspect and stage its formatting changes. For runtime checks, a separate nonprivileged test role must connect to a dedicated database named `cbms_*test*`, with no access to other non-template application databases. Its database owner sets a nonsecret random comment `cbms-isolated-test-v1:<32 lowercase hex>` and records the exact qualified database, role and marker privately. Set `APP_ENV=testing`, `DB_CONNECTION=pgsql`, `CBMS_TEST_DB_NAME`, `CBMS_TEST_DB_ROLE`, `CBMS_TEST_DB_MARKER` and private connection settings, then run `bash tools/prepublish.sh --verify-db` before `--runtime`. The guard queries the actual connection, database comment and role privileges; it rejects a database owner, privileged role, other application database access, config mismatch or absent attestation before any migration. Do not run the runtime option against shared or production data. CI tests the guard against a temporary limited role on its existing PostgreSQL 17 service.

If PHP or Composer is unavailable, record that limit and use a uniquely named isolated candidate branch rooted at the verified development head. Publish the consolidated source/tests/remediation there, inspect the exact candidate commit's complete Backend CI (PostgreSQL 17 migrations, tests, coverage ≥90%, Pint, PHPStan and dependency checks), correct and recheck on the candidate branch, then fast-forward `development/backend` to that exact green commit with an expected-head lease. An intermediate failed candidate is not a development-branch publication. Do not add intentionally failing diagnostic tests; use local `vendor/bin/pint --test -v` / `vendor/bin/phpstan analyse -v` or the candidate job logs to obtain actionable diagnostics. Keep independent acceptance separate from CI success.

GF-02B business/tenant tables are non-serving and enable RLS without runtime policies. A table-owning migration connection can create isolated fixtures; a separate runtime role must remain denied until qualified evaluator-bound policies and per-table operations are verified at their owning packages. Never treat the Owner Registry, structural Parent or Provider relationship as tenant access authority.
