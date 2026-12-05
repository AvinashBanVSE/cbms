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
