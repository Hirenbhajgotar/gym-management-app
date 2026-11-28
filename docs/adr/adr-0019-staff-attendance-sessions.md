---
title: "ADR-0019: Staff Attendance Sessions and the One-Check-In-Per-Day Supersession for Staff"
status: "Accepted"
date: "2026-11-28"
authors: "Hiren Bhajgotar (Maintainer), Backend Engineer"
tags: ["architecture", "decision", "attendance", "staff", "sessions", "biometric"]
supersedes: "docs/adr/adr-0017-normal-punch-normalization-and-shared-attendance-creator.md (staff attendance sessions only; member and trainer rules remain in force)"
superseded_by: ""
---

# ADR-0019: Staff Attendance Sessions and the One-Check-In-Per-Day Supersession for Staff

## Status

**Accepted**

This ADR supersedes [ADR-0017](adr-0017-normal-punch-normalization-and-shared-attendance-creator.md) **only for the attendance of a staff member**. The one-attendance-check-in-per-member-per-gym-per-day rule (ADR-0017 DEC-006) and the single-sensor auto-check-out inherited from [ADR-0001](adr-0001-biometric-implementation.md) (ADR-0017 DEC-003) remain in force for gym members and trainers. Every other part of ADR-0017 — normal-punch normalization, the shared creator, per-path policy flags and fail-open behavior — is unchanged. Recorded before implementation as required by spec [#382](https://github.com/Hirenbhajgotar/gym-management-app/issues/382) and this documentation slice, ticket [#383](https://github.com/Hirenbhajgotar/gym-management-app/issues/383).

## Context

Spec #382 introduces one unified staff attendance surface. A **staff member** is a person engaged by a gym as a manager, receptionist or trainer; owners and administrators are excluded, and a person holding several staff roles has one attendance history using the primary role in the order manager, receptionist, trainer. The glossary definition of **attendance check-in** has been generalized to cover members, trainers and staff members.

[ADR-0017](adr-0017-normal-punch-normalization-and-shared-attendance-creator.md) pinned one attendance check-in per subject per gym per day and treated a second verified punch as an auto-checkout. That rule fits a member visit — one visit per day is the normal case — but it cannot express a staff member's split shift, overtime or return after a **break punch**. Under the existing rule a second **punch event** closes the only record of the day, so a staff member who works two intervals in one day loses the shape of that work: there is no **attendance session** to attach breaks to, no reliable **worked hours** total, and no **present day** count against a gym-configured minimum.

The spec deliberately contradicts that decision for staff only. It requires several attendance sessions per staff member per day, break punches recorded against the open session, replay protection, cross-midnight ownership by the opening check-in, and a twelve-hour safety guard that flags the session instead of silently accepting it. Members and trainers must not regress: their existing one-check-in-per-day and auto-check-out behavior is explicitly retained.

The change must reuse the existing polymorphic attendance records rather than a separate staff store. All attendance writes must keep flowing through the one shared creator, and the after-commit observer must remain the only cache-invalidation and broadcast seam ([ADR-0018](adr-0018-attendance-cache-write-path-invalidation-and-gym-private-refresh.md)), with no new event, channel or listener. No schema, migration or feature code belongs to this ADR ticket; the implementation is staged in #384–#392.

## Decision

- **DEC-001**: For a staff member, a verified **punch event** that opens an **attendance check-in** opens an **attendance session**. The session is closed by an explicit checkout punch, a further verified punch on the same sensor, a manual checkout by an authorized user, or the twelve-hour safety guard. After a close, the next verified punch opens a new session. This supersedes ADR-0017 DEC-003 and DEC-006 **for staff attendance sessions only**.
- **DEC-002**: Keep the one-attendance-check-in-per-subject-per-gym-per-day rule and the single-sensor auto-check-out unchanged for gym members and trainers. A member's or trainer's second verified punch still closes the open check-in instead of opening another. Their receipts, denial behavior and reports are unaffected by this decision.
- **DEC-003**: Permit multiple attendance sessions for one staff member on one calendar date. Store the attendance on the existing polymorphic attendance records under a staff subject type; add the session metadata (break markers and a needs-review flag) in the implementation tickets. No separate staff attendance store and no rewrite of historical attendance rows.
- **DEC-004**: Record **break punches** — ADMS `ATTLOG` statuses `2`–`5` from a staff terminal — against the open attendance session. They do not close the session and do not add to **worked hours**. A break punch with no open session is ignored; it must not create an empty session.
- **DEC-005**: Ignore repeated punches with the same status from the same staff member and the same device within thirty seconds, and serialize concurrency at the shared creator so retries cannot create duplicate sessions. This replay rule is distinct from the retired one-check-in-per-day rule for staff and replaces it as the staff dedupe mechanism.
- **DEC-006**: Assign a session spanning midnight to the date of the check-in that opened it, with no split. That date is the one used for **present day** counting and reporting.
- **DEC-007**: Close an open session older than twelve hours automatically and flag it as needing review instead of silently accepting it. Its hours still count toward worked hours, and a manager can review the flagged session.
- **DEC-008**: Define **worked hours** as the sum of completed attendance sessions on a day, plus the tentatively open session for live display only. Define a **present day** as a calendar date on which worked hours from completed sessions reach the gym-configured minimum, default four hours; open sessions never make a day present. Introduce no overtime rule and no rounding.
- **DEC-009**: Route every verified staff punch ingress path — device-native/webhook, ADMS (including its `.aspx` alias and the Hikvision path through the event service), offline sync and manual Filament check-ins — through the one generalized shared creator. Preserve fail-open logging after door release, denial audit rows and per-path policy flags. QR attendance remains out of scope.
- **DEC-010**: Keep the after-commit attendance observer as the sole write-effect seam; extend the central cache-key service and its invalidation list with the staff subject type so exact keys and gym-anchored patterns cover staff rows under every cache store. Add no new broadcast event, channel or listener. Do not backfill staff attendance for periods before this feature, because no staff punches were recorded.

## Consequences

### Positive

- **POS-001**: Split shifts and return visits are represented as distinct attendance sessions, so manager, receptionist and trainer attendance reflects actual work instead of collapsing to one row per day.
- **POS-002**: Break punches, replay protection and the twelve-hour flag are anchored to the session, giving reliable worked hours and reviewable exceptions without changing member or trainer behavior.
- **POS-003**: One generalized creator keeps session rules from drifting between ingress paths, and the retained fail-open and denial semantics keep door access behavior unchanged.
- **POS-004**: Reusing polymorphic attendance records and the existing observer, event and cache contract means no second write-effect seam and no new tenant-isolation surface.

### Negative

- **NEG-001**: Staff and member/trainer attendance now follow different per-day rules in the same creator, so the rule applied depends on the subject type; the tests must pin both sides of that boundary.
- **NEG-002**: The shared creator grows session state (open sessions, breaks, replay window and safety guard), making it a more central component that every future ingress path must adopt.
- **NEG-003**: Tentative hours from an open session are display-only; until checkout completes, displayed worked hours can differ from the present-day count.
- **NEG-004**: A session closed by the twelve-hour guard counts its hours but needs manager review, so reported totals can include an unreviewed interval.

## Alternatives Considered

### Keep one check-in per day for staff

- **ALT-001**: **Description**: Apply ADR-0017's one-attendance-check-in-per-gym-per-day rule and single-sensor auto-check-out to staff as well.
- **ALT-002**: **Rejection Reason**: A second punch would close the day's only session, so split shifts, overtime and return visits could not be represented and break punches would have no open session to attach to. Spec #382 explicitly supersedes the rule for staff.

### Store staff attendance in a dedicated table

- **ALT-003**: **Description**: Create a separate staff attendance store with its own session rows and write path.
- **ALT-004**: **Rejection Reason**: It duplicates the polymorphic attendance model, observer and cache invalidation, and would let staff figures drift from member figures. The spec requires reusing the existing attendance records under a staff subject type.

### Split cross-midnight sessions across two dates

- **ALT-005**: **Description**: Allocate a session's hours to each calendar date it spans.
- **ALT-006**: **Rejection Reason**: Splitting would make present-day counts depend on punch timing and contradict the glossary definition, which assigns the session to the check-in date. Spec #382 rules out splitting.

### Count break punches toward worked hours or silently accept the safety guard

- **ALT-007**: **Description**: Include break intervals in worked hours and let a twelve-hour session close without a review flag.
- **ALT-008**: **Rejection Reason**: Break punches measure time on site, not work, and a silently accepted twelve-hour session hides an anomaly from the manager who must review it.

## Implementation Notes

- **IMP-001**: This ticket is documentation only: no schema, migration, column, model, service or feature code changes. The implementation is delivered by #384–#392.
- **IMP-002**: Tests for those tickets assert externally observable results — attendance rows and their times, session closure outcomes, receipt outcomes, cache values and broadcasts — never which internal class was called or how a lock was acquired.
- **IMP-003**: Use the glossary terms *Staff member*, *Punch event*, *Normal punch*, *Attendance check-in*, *Attendance session*, *Break punch*, *Worked hours* and *Present day* consistently in code-facing documentation and tests.
- **IMP-004**: The member and trainer regression surface is `tests/Feature/AdmsProtocolTest.php` and `tests/Feature/BiometricSingleAttendanceCreatorTest.php`; their existing outcomes must not change.

## References

- **REF-001**: [GLOSSARY.md](../../GLOSSARY.md) — definitions of *Staff member*, *Punch event*, *Normal punch*, *Attendance check-in*, *Attendance session*, *Break punch*, *Worked hours* and *Present day*.
- **REF-002**: [ADR-0017: Normal-Punch Normalization and Shared Attendance Creator](adr-0017-normal-punch-normalization-and-shared-attendance-creator.md) — superseded for staff attendance sessions only; DEC-003 and DEC-006 remain in force for members and trainers.
- **REF-003**: [ADR-0001: Biometric Hardware, Access Control, and Verification System Architecture](adr-0001-biometric-implementation.md) — the retained single-sensor auto-check-out decision.
- **REF-004**: [ADR-0018: Attendance Cache Write-Path Invalidation and Gym-Private Refresh](adr-0018-attendance-cache-write-path-invalidation-and-gym-private-refresh.md) — the observer, gym-private channel and central cache-key contract this decision keeps.
- **REF-005**: GitHub issues [#382](https://github.com/Hirenbhajgotar/gym-management-app/issues/382) (spec) and [#383](https://github.com/Hirenbhajgotar/gym-management-app/issues/383) (this ADR slice).
- **REF-006**: `app/Biometrics/Services/AttendanceCheckInCreator.php`, `app/Biometrics/Services/AdmsEventService.php`, `app/Services/AttendanceService.php`, `app/Observers/AttendanceObserver.php`, `app/Services/ReportCacheService.php`.
