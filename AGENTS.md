# Agent Guidelines for Gym Management App

## 🚨 Testing database safety

Never run destructive commands (`migrate:fresh`, `migrate:reset`, `db:seed`, `migrate:rollback`) against `gym_app`. Use the `composer test*` scripts or pass `--env=testing`; they target `gym_app_test`. Enforcement lives in `tests/TestCase.php`, `app/Console/Commands/TestDbFresh.php` and `phpunit.xml`. Full command list, isolated databases and the mental model: `docs/codebase/TESTING.md`.

## Build/Lint/Test Commands
- **Build**: `npm run build` (Vite) or `composer run dev` (full stack)
- **Lint**: `vendor/bin/pint --dirty --format agent` (PHP formatting)
- **Check**: `composer check` (Pint, PHPStan configs and guardrail scripts)
- **Test**: `docker-compose exec -T app composer test` (host `composer test*` cannot resolve `DB_HOST=db`; see `docs/codebase/TESTING.md`)
- **Focused test**: `docker-compose exec -T app composer test:focus -- tests/Feature/Path/ToTest.php`
- **Test DB reset**: `docker-compose exec app composer test:db:reset` (uses --env=testing, hits gym_app_test)
- **Test + reset**: `docker-compose exec app composer test:fresh` (reset test DB, then run phpunit)
- **Single test**: `docker-compose exec app php artisan test --filter=TestName`
- **After PHP/Blade edits in dev**: run `bash scripts/opcache-reset.sh` (clears compiled views, rebuilds Filament's component cache, restarts `app` to reset OPcache, then waits until ready). The dev container sets `opcache.validate_timestamps=0`, so edits stay invisible until this runs.
- **Worktree tests**: run on the Windows host per `docs/agents/worktrees.md`; `docker-compose exec` from a worktree tests the primary checkout.

## Code Style Guidelines
- **PHP**: Laravel 12, PHP 8.2, `declare(strict_types=1);`, constructor property promotion, explicit return types, PHPDoc blocks
- **Naming**: camelCase variables/methods, PascalCase classes, kebab-case files
- **Formatting**: 4 spaces PHP, Laravel Pint preset, single quotes
- **Frontend**: Tailwind v4 (`@import "tailwindcss"`, gap for spacing, dark: mode)
- **Filament styling**: before editing a Filament Blade partial, read `docs/codebase/FILAMENT_STYLING.md`; panel pages do not load the app's Vite CSS.
- **Components**: Volt single-file for Livewire, Flux UI components
- **Architecture**: MVC pattern, Filament resources, multi-tenant with tenant_id

## Framework Rules
- Use artisan commands for file generation
- Use docker-compose command for docker and artisan commands
- Drop tenant scopes with `withoutGlobalScopesExcept([SoftDeletingScope::class])`, never a bare `withoutGlobalScopes()`; `scripts/check-soft-delete-scope.php` rejects it
- Test with PHPUnit/Pest, eager loading for N+1 prevention
- Use Volt for interactive components; review-time judgement calls: `CODING_STANDARDS.md`
- Run larastan/phpstan for static analysis
- Use Boost's `database-schema`, `database-query` and `tinker` tools for database inspection and debugging.

## Agent workflow

- **Before any commit, merge or push**: ask for explicit authorization; leave changes in the working tree until then.
- **Before opening a PR**: derive the base from branch ancestry with `git merge-base --is-ancestor <base> HEAD`; `integration/*` branches usually base on `feature/staff-panel`, the worktree source branch. See `docs/agents/worktrees.md`.
- **Autonomous runs** (`implement`, `implement-spec`, `spec`): ask once at the start for commit/merge/push authorization; that answer covers the run. If declined, leave changes in the working tree.
- **Local quality gate**: run `composer check` before review or commit; install the pre-commit hook once with `composer hooks:install`.
- **Decision rounds**: use OpenCode's native question tool, not a markdown list of questions.
- **Webhook changes**: read `docs/agents/webhooks.md` before adding or changing a provider webhook.
- **WhatsApp provider work**: read `docs/agents/whatsapp-providers.md` before resolving a provider, writing provider-aware copy, or creating template fixtures.
- **Isolated worktrees and subagent batches**: see `docs/agents/worktrees.md` for bootstrap, isolated test databases, host test commands, and the two-subagent limit.
- **Page changes**: when a change touches page-rendering code (Filament page or resource page, Livewire component, controller-rendered Blade view, or public route that renders HTML), run `docker-compose exec -T app php artisan test --compact tests/Feature/PageScanSmokeTest.php` once after the last such change, as the **last verification step** after focused tests and Pint. It renders every Filament and non-Filament page and fails with one aggregated list of pages that return HTTP 500 or throw. Host PHP lacks `imagick`, so this test must run in the app container. While iterating, pass `-e PAGE_SCAN_FILTER=<substring>` before the service name (comma-separated matches against label, URL or panel). Do not rerun the full scan for later edits that touch only tests, docs, config or non-rendering PHP; a green scan after the last page-code change still stands. Details: `docs/codebase/TESTING.md`. On an integration branch with several page-changing tickets, run focused page tests per ticket and the full scan once at the final integration tip. If the change adds a parameterized non-Filament GET route, classify it in the test's special-case map or exclusion list; the scan fails by design until you do.

## graphify

In the primary checkout, when `graphify-out/graph.json` exists, run `graphify query "<question>"` before your first grep, search or source read for a codebase question; worktrees read files directly. After changing code, run `graphify update .` so the local graph stays current. The pre-commit hook runs the same update when `graphify` is installed. Full rules: `docs/agents/graphify.md`.

## Navigation

- **Laravel/PHP conventions**: before Laravel/PHP work, read `.cursor/rules/laravel-boost.mdc` (Laravel Boost source of truth) and activate the relevant domain skills: `laravel-best-practices`, `laravel-filament`, `laravel-security`, `laravel-specialist`, `laravel-intelligent-refactor`, `fluxui-development`, `volt-development`, `tailwindcss-development`, `frontend-design`, `phpunit-best-practices`.
- **Coding standards** (review-time judgement calls): `CODING_STANDARDS.md`
- **Testing and database safety**: `docs/codebase/TESTING.md`
- **Filament styling**: `docs/codebase/FILAMENT_STYLING.md`
- **Issue tracker**: GitHub Issues (`Hirenbhajgotar/gym-management-app`) via the `gh` CLI; see `docs/agents/issue-tracker.md`
- **Triage labels**: five canonical roles mapped 1:1 to their label strings; see `docs/agents/triage-labels.md`
- **Domain docs**: single-context `GLOSSARY.md` + `docs/adr/` at the repo root; see `docs/agents/domain.md`
- **Permissions**: adding a Filament page/resource or debugging a hidden/403 surface; see `docs/agents/permissions.md`
- **Provider webhooks**: `docs/agents/webhooks.md`
- **Worktrees and subagents**: `docs/agents/worktrees.md`
- **Graphify**: `docs/agents/graphify.md`
- **WhatsApp providers**: `docs/agents/whatsapp-providers.md`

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
