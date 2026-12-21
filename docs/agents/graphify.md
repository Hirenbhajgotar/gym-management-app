# Graphify rules

The project keeps a local knowledge graph in `graphify-out/`. It is a gitignored build artifact of `graphify update .` and is never committed.

## In the primary checkout

When `graphify-out/graph.json` exists, run `graphify query "<question>"` before your first grep, search or source-file read for a codebase question. Read raw files only for lines the graph or an earlier read already located.

- Use `graphify query "<question>"` for a scoped subgraph, usually much smaller than a raw grep.
- Use `graphify path "<A>" "<B>"` for relationships and `graphify explain "<concept>"` for focused concepts.
- If `graphify-out/wiki/index.md` exists, use it for broad navigation instead of raw source browsing.
- Read `graphify-out/GRAPH_REPORT.md` only for broad architecture review, or when query, path and explain do not surface enough context.
- Put these rules in every subagent prompt that explores code in the primary checkout.
- After changing code, run `graphify update .` to keep the local graph current. It is AST-only and costs no API calls. The pre-commit hook runs the same update when `graphify` is on `PATH`, so a commit refreshes the graph automatically.

Dirty graphify files are expected after hooks or incremental updates and are not a reason to skip a query. Skip only when the task is about stale or incorrect graph output, or when the user explicitly says not to use it.

Keep the installed skill in sync with the package: `graphify install --platform agents`. The installed graphify git hooks print rebuild notices on commit and branch switches; prefix those git commands with `GRAPHIFY_SKIP_HOOK=1` when the change is docs/config only. The repo's own pre-commit hook already skips its `graphify update` call when no PHP files are staged.

## In worktrees

Worktrees do not copy `graphify-out/`. Read files directly and do not run `graphify query`.

## Slash command

When the user types `/graphify`, use the installed graphify skill or instructions before doing anything else.
