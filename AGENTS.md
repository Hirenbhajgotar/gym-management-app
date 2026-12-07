# Agent Guidelines for Gym Management App

## 🚨 TESTING DATABASE SAFETY RULES (READ FIRST)

**The main database is `gym_app`. The test database is `gym_app_test`. NEVER run destructive commands against `gym_app` while testing.**

### ❌ NEVER run these against the main database during a testing workflow

```bash
# WRONG - nukes gym_app (the main/production-ish database)
docker-compose exec app php artisan migrate:fresh
docker-compose exec app php artisan migrate:fresh --seed
docker-compose exec app php artisan migrate:reset
docker-compose exec app php artisan db:seed
docker-compose exec app php artisan migrate:rollback

# WRONG - hits gym_app because the OS env var DB_DATABASE=gym_app is inherited
php artisan migrate:fresh
php artisan db:seed
```

### ✅ ALWAYS use one of these for test-database operations

```bash
# Preferred: composer scripts (auto-pass --env=testing and use the safety command)
docker-compose exec app composer test:db:reset         # migrate:fresh on gym_app_test
docker-compose exec app composer test:db:reset:seed    # migrate:fresh --seed on gym_app_test
docker-compose exec app composer test:fresh            # reset + run phpunit
docker-compose exec app composer test:fresh:seed       # reset --seed + run phpunit
docker-compose exec app composer test                  # run phpunit (already uses gym_app_test)

# Acceptable: pass --env=testing explicitly
docker-compose exec app php artisan migrate:fresh --env=testing
docker-compose exec app php artisan migrate:fresh --env=testing --seed
docker-compose exec app php artisan db:seed --env=testing

# Acceptable: safe custom artisan command
docker-compose exec app php artisan app:test-db-fresh --env=testing
docker-compose exec app php artisan app:test-db-fresh --env=testing --seed
docker-compose exec app php artisan app:test-db-fresh --env=testing --test-database=gym_app_test_<suffix>

# Per-worktree isolated test database (run from the worktree itself, not via docker-compose exec)
composer test:isolated -- tests/Feature/Path/ToTest.php
```

### Defense-in-depth: existing safety mechanisms

- `tests/TestCase.php::setUp()` **aborts the test run with `$this->fail()`** if `database.connections.mysql.database` resolves to `gym_app`.
- `app/Console/Commands/TestDbFresh.php` **refuses to run** if the resolved database is `gym_app`.
- `phpunit.xml` overrides `DB_DATABASE` to `gym_app_test` with `force="true"`.
- `.env.testing` is loaded when `--env=testing` is passed.
- The MySQL container auto-creates `gym_app_test` on first boot via `docker/mysql-test-init/01-create-test-db.sh`.

### Mental model

- `composer test` / `php artisan test` → safe (uses gym_app_test via phpunit.xml).
- `composer test:fresh` / `composer test:db:reset` → safe (forces --env=testing, runs safety command).
- `composer test:isolated` → safe (creates/migrates `gym_app_test_<suffix>`; `TEST_DB_NO_RESET=1` reuses it).
- `app:test-db-fresh --env=testing --test-database=gym_app_test_<suffix>` → safe (only names accepted by `App\Support\TestDatabaseName::isSafe`; `gym_app` is always rejected).
- `php artisan migrate:fresh` (no flag) → DANGEROUS, hits gym_app.
- `php artisan migrate:fresh --env=testing` → safe (loads .env.testing).

**When in doubt, use the composer scripts. They are the safest path.**

## Build/Lint/Test Commands
- **Build**: `npm run build` (Vite) or `composer run dev` (full stack)
- **Lint**: `vendor/bin/pint --dirty --format agent` (PHP formatting)
- **Check**: `composer check` (Pint, PHPStan configs and guardrail scripts)
- **Test**: `composer run test` or `docker-compose exec app php artisan test`
- **Focused test**: `composer test:focus -- tests/Feature/Path/ToTest.php`
- **Test DB reset**: `docker-compose exec app composer test:db:reset` (uses --env=testing, hits gym_app_test)
- **Test + reset**: `docker-compose exec app composer test:fresh` (reset test DB, then run phpunit)
- **Single test**: `docker-compose exec app php artisan test --filter=TestName`
- **Worktree tests**: run on the Windows host per `docs/agents/worktrees.md`; `docker-compose exec` from a worktree tests the primary checkout.

## Code Style Guidelines
- **PHP**: Laravel 12, PHP 8.2, `declare(strict_types=1);`, constructor property promotion, explicit return types, PHPDoc blocks
- **Naming**: camelCase variables/methods, PascalCase classes, kebab-case files
- **Formatting**: 4 spaces PHP, Laravel Pint preset, single quotes
- **Frontend**: Tailwind v4 (`@import "tailwindcss"`, gap for spacing, dark: mode)
- **Components**: Volt single-file for Livewire, Flux UI components
- **Architecture**: MVC pattern, Filament resources, multi-tenant with tenant_id

## Framework Rules
- Follow Gemini rules (GEMINI.md)
- Follow Kilo Code rules (.kilocode/rules/laravel-gym-app.md)
- Use artisan commands for file generation
- Use docker-compose command for docker and artisan commands
- Test with PHPUnit/Pest, eager loading for N+1 prevention
- Run pint before commits, use Volt for interactive components
- Run larastan/phpstan for static analysis
- Use Boost's `database-schema`, `database-query` and `tinker` tools for database inspection and debugging.

## Agent workflow

- **Before any commit, merge or push**: ask for explicit authorization; leave changes in the working tree until then.
- **Autonomous runs** (`implement`, `implement-spec`, `spec`): ask once at the start for commit/merge/push authorization; that answer covers the run. If declined, leave changes in the working tree.
- **Local quality gate**: run `composer check` before review or commit; install the pre-commit hook once with `composer hooks:install`.
- **Decision rounds**: use OpenCode's native question tool, not a markdown list of questions.
- **Webhook changes**: read `docs/agents/webhooks.md` before adding or changing a provider webhook.
- **Isolated worktrees and subagent batches**: see `docs/agents/worktrees.md` for bootstrap, isolated test databases, host test commands, and the two-subagent limit.
- **Page changes**: when a change touches any page (Filament page or resource page, Livewire component, controller-rendered Blade view, or public route that renders HTML), run `docker-compose exec -T app php artisan test --compact tests/Feature/PageScanSmokeTest.php` as the **last verification step**, after focused tests and Pint. It renders every Filament and non-Filament page and fails with one aggregated list of pages that return HTTP 500 or throw. It takes several minutes, which is why it runs last. If the change adds a parameterized non-Filament GET route, classify it in the test's special-case map or exclusion list; the scan fails by design until you do.

Before Laravel/PHP work: read `.cursor/rules/laravel-boost.mdc` (source of truth for version-specific conventions) and activate the relevant domain skills.

## graphify

This project has a local knowledge graph at graphify-out/ with god nodes, community structure, and cross-file relationships. The directory is gitignored: it is a build artifact of `graphify update .` and is never committed.

When the user types `/graphify`, use the installed graphify skill or instructions before doing anything else.

Rules:
- When graphify-out/graph.json exists in the primary checkout, run `graphify query "<question>"` before your first grep, search or source-file read for a codebase question, and put this rule in every subagent prompt that explores code. Read raw files only for lines the graph or an earlier read already located. Use `graphify path "<A>" "<B>"` for relationships and `graphify explain "<concept>"` for focused concepts. These return a scoped subgraph, usually much smaller than GRAPH_REPORT.md or raw grep output.
- Worktrees do not copy `graphify-out/`; when working in a worktree, read files directly instead of running `graphify query`.
- Dirty graphify-out/ files are expected after hooks or incremental updates; dirty graph files are not a reason to skip graphify. Only skip graphify if the task is about stale or incorrect graph output, or the user explicitly says not to use it.
- If graphify-out/wiki/index.md exists, use it for broad navigation instead of raw source browsing.
- Read graphify-out/GRAPH_REPORT.md only for broad architecture review or when query/path/explain do not surface enough context.
- After modifying code, run `graphify update .` to keep the local graph current (AST-only, no API cost).
- `graphify-out/` is gitignored and must stay out of git. Never `git add -f` it; a stale local graph is fine for commits because CI and the deploy build do not use it.

## Open Code Review Instructions

These instructions are for AI assistants handling code review in this project.

Always open `.ocr/skills/SKILL.md` when the request:
- Asks for code review, PR review, or feedback on changes
- Mentions "review my code" or similar phrases
- Wants multi-perspective analysis of code quality
- Asks to map, organize, or navigate a large changeset

Use `.ocr/skills/SKILL.md` to learn:
- How to run the 8-phase review workflow
- How to generate a Code Review Map for large changesets
- Available reviewer personas and their focus areas
- Session management and output format

Keep this managed block so `ocr init` can refresh the instructions.
<!-- OCR:END -->

## Agent skills

### Issue tracker

Issues live in GitHub Issues (`Hirenbhajgotar/gym-management-app`) via the `gh` CLI. See `docs/agents/issue-tracker.md`.

### Triage labels

Five canonical triage roles mapped 1:1 to their default label strings. See `docs/agents/triage-labels.md`.

### Domain docs

Single-context: `GLOSSARY.md` + `docs/adr/` at the repo root. See `docs/agents/domain.md`.

### Permissions

Adding a Filament page/resource or debugging a hidden/403 permission surface: see `docs/agents/permissions.md`.
