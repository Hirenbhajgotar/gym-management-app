---
title: "ADR-0021: Staged Trainer-to-User Identity Folding and No Standalone Staff-Member Table"
status: "Accepted"
date: "2026-11-28"
authors: "Hiren Bhajgotar (Maintainer), Backend Engineer"
tags: ["architecture", "decision", "identity", "trainers", "staff", "tenancy"]
supersedes: ""
superseded_by: ""
---

# ADR-0021: Staged Trainer-to-User Identity Folding and No Standalone Staff-Member Table

## Status

**Accepted**

Recorded before implementation as required by spec [#382](https://github.com/Hirenbhajgotar/gym-management-app/issues/382) and this documentation slice, ticket [#383](https://github.com/Hirenbhajgotar/gym-management-app/issues/383). This ADR supersedes no earlier ADR; it confirms that the previously removed standalone staff-members identity design stays removed.

## Context

The glossary defines a **staff member** as a person engaged by a gym in the role of manager, receptionist or trainer, with owners and administrators excluded and multiple staff roles counting as one person with one attendance history. Managers and receptionists already have user accounts with gym-scoped roles, but the trainer roster is a separate model with no user link. A trainer therefore cannot sign in to the planned role-based trainer app, and trainer attendance sits in a second bucket that cannot be reported alongside other staff.

The repository already tried and reversed a separate identity design: `staff_members` and `gym_staff_members` tables were created in June 2025 and removed by `2025_06_29_130251_remove_staff_members_table_and_gym_staff_members_table.php`. Reintroducing a standalone staff identity would recreate two sources of truth — a staff row and a user row — split the single attendance history the glossary requires, and repeat a design the project deliberately abandoned.

Spec #382 chooses a staged fold instead. It requires a nullable user link on the trainer roster, matching existing trainers to trainer-role users by gym and email, creating a user account with the trainer role for unmatched trainers, and remapping historical trainer attendance through that link so it appears on the staff page without a schema rewrite. The trainer roster remains a compatibility alias until the role-based trainer app ships, then is removed. One implementation wrinkle to reconcile during #384: the user-role seeder already writes a `user_id` onto trainer rows even though the trainer model and original migration do not declare one.

## Decision

- **DEC-001**: Fold trainer identity towards users in stages: add a nullable user link to the trainer roster; match existing trainers to trainer-role users by gym and email; create a user account with the trainer role for unmatched trainers through the existing tenant-role assignment flow; and remap historical trainer attendance through that link. Keep the trainer roster as a compatibility alias until the role-based trainer app ships, then remove it.
- **DEC-002**: Do **not** reintroduce a standalone staff-member identity table. `staff_members` and `gym_staff_members` stay removed. Staff identity is the existing user plus gym-scoped role; where several staff roles are active, one history is shown under the primary role in the order manager, receptionist, trainer, and owners and administrators are excluded.
- **DEC-003**: Keep attendance polymorphic and type-scoped. New staff punches use a staff subject type on the existing attendance records; historical trainer attendance stays readable through the compatibility mapping until the trainer surface is contracted in #392. Aggregations must filter by subject type so staff IDs cannot be mixed with member or trainer IDs.
- **DEC-004**: Match by gym and email, not email alone. Give each created user the trainer role and the correct `gym_user` pivot, assert that no duplicate identities are produced, and keep the mapping tenant-isolated. Reconcile the seeder's existing `user_id` usage with the declared trainer schema during #384 rather than treating it as a new identity store.
- **DEC-005**: Do not perform a one-shot migration of the trainer roster into the users table; the staged link and backfill are the whole scope of this decision. No schema, migration or feature code belongs to this ADR ticket — implementation is delivered in #384 and #392.
- **DEC-006**: Use the glossary vocabulary as authoritative. In particular, a **staff member** is one person regardless of how many staff roles they hold, and an **attendance check-in** for that person opens the attendance sessions defined in [ADR-0019](adr-0019-staff-attendance-sessions.md).

## Consequences

### Positive

- **POS-001**: Every trainer can eventually sign in, and trainer attendance can be reported on the single staff page alongside managers and receptionists.
- **POS-002**: Historical trainer attendance remains readable after the link is created, without rewriting attendance rows.
- **POS-003**: Reusing users and gym-scoped roles keeps one identity and one attendance history per staff member, and avoids the split that a standalone table would create.
- **POS-004**: The staged, tenant-scoped backfill can be verified incrementally and rolled out without a big-bang migration.

### Negative

- **NEG-001**: The trainer roster exists as a compatibility alias for a period, so identity code must respect both the link and the roster until #392 contracts the old surface.
- **NEG-002**: Matching by gym and email can leave trainers without a matching user; those must be auto-created, which adds a user-creation path that needs careful tenant and role checks.
- **NEG-003**: The seeder's undeclared `user_id` usage must be reconciled; until then the schema and the seeder disagree about the trainer identity shape.

## Alternatives Considered

### Reintroduce a standalone staff-member table

- **ALT-001**: **Description**: Create a new `staff_members` identity table and hang all staff attendance off it.
- **ALT-002**: **Rejection Reason**: The project already removed `staff_members` and `gym_staff_members` because a second identity source splits the one staff history the glossary requires, duplicates role data and would need its own consent, enrollment and reporting paths. Spec #382 explicitly rules it out.

### One-shot migration of trainers into users

- **ALT-003**: **Description**: Delete the trainer roster in a single migration, moving every trainer row into the users table at once.
- **ALT-004**: **Rejection Reason**: It is outside the spec's scope, risks losing the link to historical trainer attendance, and cannot be staged or verified per tenant. The compatibility alias exists precisely to avoid this cutover.

### Leave trainers unlinked

- **ALT-005**: **Description**: Keep trainer attendance in its separate bucket and never link trainers to users.
- **ALT-006**: **Rejection Reason**: Trainers could not sign in to the planned trainer app and their attendance would remain outside the unified staff surface, which is the problem spec #382 sets out to solve.

## Implementation Notes

- **IMP-001**: This ticket is documentation only: no schema, migration, model, command or feature code changes. The nullable link, backfill and remapping are delivered in #384 and #392.
- **IMP-002**: Identity tests assert externally observable results — no duplicate users, correct gym-scoped trainer role and pivot, historical attendance still readable, and no cross-tenant visibility — not internal mapping calls.
- **IMP-003**: Use the glossary terms *Staff member*, *Attendance check-in*, *Attendance session* and *Worked hours* consistently in code-facing documentation and tests.
- **IMP-004**: After the #392 removals, update the two-type allow-list assertions deliberately rather than deleting the safety checks, and keep member and trainer punch behavior unchanged.

## References

- **REF-001**: [GLOSSARY.md](../../GLOSSARY.md) — definition of *Staff member* and the generalized *Attendance check-in*.
- **REF-002**: [ADR-0019: Staff Attendance Sessions and the One-Check-In-Per-Day Supersession for Staff](adr-0019-staff-attendance-sessions.md) — the attendance-session rule a staff member's check-in opens.
- **REF-003**: [ADR-0017: Normal-Punch Normalization and Shared Attendance Creator](adr-0017-normal-punch-normalization-and-shared-attendance-creator.md) — the shared creator that all punch ingress must keep using.
- **REF-004**: [ADR-0018: Attendance Cache Write-Path Invalidation and Gym-Private Refresh](adr-0018-attendance-cache-write-path-invalidation-and-gym-private-refresh.md) — cache-key and refresh contract that the staff subject type extends.
- **REF-005**: GitHub issues [#382](https://github.com/Hirenbhajgotar/gym-management-app/issues/382) (spec) and [#383](https://github.com/Hirenbhajgotar/gym-management-app/issues/383) (this ADR slice).
- **REF-006**: `app/Models/Trainer.php`, `app/Models/User.php`, `app/Models/EmployeeDetail.php`, `database/seeders/UserRoleAssignmentSeeder.php`, `app/Services/AttendanceService.php`, `database/migrations/2025_06_29_130251_remove_staff_members_table_and_gym_staff_members_table.php`.
