# Coding Standards

Review-time judgement calls only. Mechanical rules (formatting, import safety, inline comments) live in `composer check`, `scripts/check-inline-comments.php`, and the pre-commit hook — do not restate them here.

## Domain state uses backed enums

Model attributes representing a closed set of states must use a PHP backed enum and an Eloquent enum cast. Use enum cases in PHP comparisons, `->value` at the database and form boundaries, and a labelled enum for Filament options. Do not introduce string constants such as `STATUS_*`, `CADENCE_*` or `AUDIENCE_MODE_*` on a model for a new closed set.

Rationale: spec #419 first modelled series status, cadence and audience mode as string constants; review and user feedback required a typed refactor afterwards. A closed domain set deserves a type that can be searched, exhaustively matched, and cast in one place.

## Navigation

- Laravel/PHP version conventions: `.cursor/rules/laravel-boost.mdc`
- Testing and database safety: `docs/codebase/TESTING.md`
- Filament styling: `docs/codebase/FILAMENT_STYLING.md`
- Issue closing workflow: `docs/agents/issue-tracker.md`
