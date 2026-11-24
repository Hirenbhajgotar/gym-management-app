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

On Windows PowerShell, replace `cp -r vendor` with `Copy-Item -Recurse vendor ../<slug>/vendor`.

Do not copy `graphify-out/`: its regenerated artifacts stay in the primary checkout. Confirm the branch is based on the integration tip before starting; reset onto it if it is not.
