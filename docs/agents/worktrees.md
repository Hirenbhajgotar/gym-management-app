# Isolated worktrees

Use one worktree per ticket, based on the current integration branch.

```bash
git worktree add -b ticket/<slug> ../<slug> integration/<branch>
cp -r vendor ../<slug>/vendor
cp .env ../<slug>/.env
cp .env.testing ../<slug>/.env.testing
cd ../<slug>
git merge-base --is-ancestor integration/<branch> HEAD
```

On Windows, replace `cp -r vendor` with `robocopy "<repo>\vendor" "<worktree>\vendor" //E //NFL //NDL //NJH //NJS //NP //R:1 //W:1`. Git Bash needs the doubled slashes, and robocopy exit code 1 means success, so keep the env copy in a separate command. `cp -r vendor` takes more than ten minutes on this machine; robocopy finishes reliably.

## Testing from a worktree

The Docker `app` container bind-mounts the primary checkout, so `docker-compose exec app ...` from a worktree runs the primary checkout's code. Run tests on the Windows host from the worktree:

```bash
DB_HOST=127.0.0.1 DB_PORT=3307 DB_USERNAME=root DB_PASSWORD=root \
  php artisan test --env=testing --compact <path-or-filter>
```

`phpunit.xml` forces `DB_DATABASE=gym_app_test`. Never run `migrate:fresh` or `db:seed` without `--env=testing`.

## Subagent batches

Launch at most two background subagents at once; wait for both to finish before the next batch. More than two concurrent subagents can crash the harness session.

Do not copy `graphify-out/`: its regenerated artifacts stay in the primary checkout. Confirm the branch is based on the integration tip before starting; reset onto it if it is not.
