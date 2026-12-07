# Isolated worktrees

Use one worktree per ticket, based on the current integration branch. Bootstrap it with the script:

```bash
php scripts/worktree-bootstrap.php ../<slug> ticket/<slug> integration/<branch>
```

The script creates the worktree, copies `.env` and `.env.testing`, and prepares `vendor/`. On Windows it copies `vendor/` with multi-threaded robocopy; never use a directory junction because `git worktree remove` follows it and can delete the primary checkout's vendor. On Unix it creates a symlink, which `git worktree remove` safely unlinks. If a new class is not autoloaded in a worktree, run `composer dump-autoload` in the primary checkout.

Do not copy `graphify-out/`: it stays in the primary checkout. In a worktree, read files directly instead of running `graphify query`.

## Isolated test databases

Concurrent agents must not share `gym_app_test`. Run focused tests against a per-worktree database:

```bash
cd ../<slug>
composer test:isolated -- tests/Feature/Path/ToTest.php
```

The script creates and migrates `gym_app_test_<suffix>` and runs the tests with `DB_TEST_DATABASE` set. The suffix comes from `TEST_DB_SUFFIX`, or from the branch name when the variable is absent. Reuse the same suffix for a rerun so the schema is reused; `app:test-db-fresh --database=<name>` also accepts an explicit isolated database name.

## Testing from a worktree

The Docker `app` container bind-mounts the primary checkout, so `docker-compose exec app ...` from a worktree runs the primary checkout's code. Run tests on the Windows host from the worktree:

```bash
DB_HOST=127.0.0.1 DB_PORT=3307 DB_USERNAME=root DB_PASSWORD=root \
  php artisan test --env=testing --compact <path-or-filter>
```

`phpunit.xml` defaults to `gym_app_test`; `tests/TestCase.php` honours `DB_TEST_DATABASE` and `DB_DATABASE_TEST` for isolated runs, and the safety guards still reject `gym_app`. Never run `migrate:fresh`, `migrate:reset` or `db:seed` without `--env=testing`.

## Subagent batches

Launch at most two background subagents at once; wait for both to finish before the next batch. More than two concurrent subagents can crash the harness session.

Confirm the branch is based on the integration tip before starting; reset onto it if it is not.
