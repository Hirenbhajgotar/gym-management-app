# Isolated worktrees

Use one worktree per ticket, based on the current integration branch. Bootstrap it with the script:

```bash
php scripts/worktree-bootstrap.php ../<slug> ticket/<slug> integration/<branch>
```

The script creates the worktree, copies `.env` and `.env.testing`, prepares `vendor/`, and warms `bootstrap/cache/blade-icons.php` via `php artisan icons:cache --env=testing` so the first test boot does not rescan every SVG icon set (~100s per test on Windows without the cache). On Windows it copies `vendor/` with multi-threaded robocopy; never use a directory junction because `git worktree remove` follows it and can delete the primary checkout's vendor. On Unix it creates a symlink, which `git worktree remove` safely unlinks. If a new class is not autoloaded: on Windows (the worktree owns a copied vendor) run `composer dump-autoload` in the worktree; on Unix (the worktree shares the primary vendor symlink) run it in the primary checkout, and only when the class exists there.

Do not copy `graphify-out/`: it stays in the primary checkout. In a worktree, read files directly instead of running `graphify query`.

## Isolated test databases

Concurrent agents must not share `gym_app_test`. Run focused tests against a per-worktree database:

```bash
cd ../<slug>
composer test:isolated -- tests/Feature/Path/ToTest.php
```

The first run creates and migrates `gym_app_test_<suffix>` through `app:test-db-fresh` and runs the tests with `DB_TEST_DATABASE` set. The suffix comes from `TEST_DB_SUFFIX`, or from the branch name when the variable is absent; a detached HEAD falls back to the short commit SHA. Reruns automatically reuse a schema that already has the `migrations` table, so the slow DDL replay runs only once. Pass `--no-reset` or set `TEST_DB_NO_RESET=1` to skip detection and force reuse.

```bash
TEST_DB_NO_RESET=1 composer test:isolated -- tests/Feature/Path/ToTest.php
composer test:isolated -- --no-reset tests/Feature/Path/ToTest.php
```

`app:test-db-fresh --test-database=<name>` also accepts an explicit isolated database name. Only names accepted by `App\Support\TestDatabaseName::isSafe` are allowed; `gym_app` is always rejected.

## Testing from a worktree

The Docker `app` container bind-mounts the primary checkout, so `docker-compose exec app ...` from a worktree runs the primary checkout's code. Run tests on the Windows host from the worktree:

```bash
DB_HOST=127.0.0.1 DB_PORT=3307 DB_USERNAME=root DB_PASSWORD=root \
  php artisan test --env=testing --compact <path-or-filter>
```

`phpunit.xml` forces `DB_DATABASE=gym_app_test`; `tests/TestCase.php` honours `DB_TEST_DATABASE`/`DB_DATABASE_TEST` for isolated runs, and the safety guards still reject `gym_app`. Never run `migrate:fresh`, `migrate:reset` or `db:seed` without `--env=testing`.

## Opening a pull request

Derive the PR base from branch ancestry, not from the repository's default branch. `integration/*` branches are cut from the current integration branch, usually `feature/staff-panel`, so that branch is the PR base. Confirm before creating the PR:

```bash
git merge-base --is-ancestor feature/staff-panel HEAD
git branch -r --contains HEAD
```

Check the remote branch list when the integration branch is ambiguous. A PR based on the wrong branch produces a large, misleading diff and has to be rebased through `gh pr edit`.

## Subagent batches

Launch at most two background subagents at once; wait for both to finish before the next batch. More than two concurrent subagents can crash the harness session.

Confirm the branch is based on the integration tip before starting; reset onto it if it is not. After switching models, dispatch fresh subagent sessions from the existing worktree state; resuming a pre-switch session keeps the old model.
