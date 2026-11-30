---
title: "ADR-0017: Normal-Punch Normalization and Shared Attendance Creator"
status: "Accepted"
date: "2026-11-21"
authors: "Hiren Bhajgotar (Maintainer), Backend Engineer"
tags: ["architecture", "decision", "biometric", "adms", "attendance", "normalization"]
supersedes: ""
superseded_by: "docs/adr/adr-0019-staff-attendance-sessions.md (staff attendance sessions only; member and trainer rules remain in force)"
---

# ADR-0017: Normal-Punch Normalization and Shared Attendance Creator

## Status

**Accepted**

**Superseded in part** by [ADR-0019](adr-0019-staff-attendance-sessions.md) for **staff attendance sessions only**: DEC-003 and DEC-006 no longer apply to a staff member, who may have several attendance sessions in one day. All member and trainer behavior, normal-punch normalization, the shared creator and fail-open semantics governed here remain in force.

## Context

Biometric terminals deliver a **punch event** — a raw verification signal received from a biometric terminal, before the system decides whether it grants access. The eSSL/ZKTeco ADMS `ATTLOG` protocol encodes the direction of that punch event in a status field. The application accepted only status `0` (check-in) and status `1` (explicit check-out) as attendance-bearing, and ignored statuses `2`–`5` (break and overtime).

ZKTeco/eSSL firmware also emits status `255` for a *normal punch*: an ordinary verification carrying no in/out direction. A **normal punch** is a valid, verified verification, but because `255` fell outside the accepted `0`/`1` set it was filtered out by `AdmsEventService::processEvent()`. The terminal displayed a verified punch and released the door, yet no **attendance check-in** — the attendance record opened for a member when a verified punch event grants access — was ever created.

The defect was observed on the back-door ADMS terminal (gym 1, device id 6, serial `EUF7262500413`, purpose `door_access`, ADMS enabled). Between 17 and 21 November 2026 it produced eleven punch events. Every corresponding `biometric_event_receipts` row was `ignored`, had a null `attendance_id`, and carried `payload_summary.denial_reason = "status_255"`. Device purpose was not the cause: `door_access` permits attendance and only `DoorAccessNoAttendance` suppresses it. The status filter on accepted codes was the sole cause, so every verified normal punch was silently lost from attendance lists, dashboards and reports.

Attendance row creation was also duplicated across three ingress paths — the device-native/webhook check-in service, the ADMS event service (which also serves Hikvision ISAPI events), and the offline sync service. Duplicated logic risks the one-check-in-per-member-per-gym-per-day rule drifting between paths.

## Decision

- **DEC-001**: Normalize an ADMS `ATTLOG` status of `255` (a normal punch) to a check-in at the ADMS event boundary in `AdmsEventService::processEvent()`, before member resolution and guard checks. Keep status `0` as check-in, status `1` as explicit check-out, and keep statuses `2`–`5` ignored.
- **DEC-002**: Apply the normalization in the event service, not in a controller, so the ADMS push route (including its `.aspx` alias) and the Hikvision event route both get identical behavior without separate status mappings.
- **DEC-003**: Retain the documented single-sensor auto-check-out from [ADR-0001](adr-0001-biometric-implementation.md): when a status-0 or normalized normal punch arrives and an open attendance check-in already exists for that member and gym on that date, close the open record instead of creating a second one. This resolves the tension between "an entry punch never closes an attendance record" and the original auto-check-out decision in favour of the original decision.
- **DEC-004**: Extract attendance row creation into one shared creator used by the device-native/webhook check-in service, the ADMS event service, and the offline sync service. Hikvision continues to flow through the ADMS event service; QR and manual Filament check-ins are out of scope.
- **DEC-005**: Have the shared creator accept the member, gym, device, punch time, verification metadata (method, scores, result, offline identifier, sync time, source IP) and explicit per-path policy flags for door-only devices, denial audit rows and check-out handling, and return a normalized outcome of `created`, `ignored` or `denied` so existing receipt and broadcast behavior is unchanged.
- **DEC-006**: Enforce the one-attendance-check-in-per-member-per-gym-per-day rule with an application-level row lock inside the shared creator. A duplicate punch is ignored: it neither creates a new row nor resets an existing one, while ADMS exit scans can still find and close the active row.
- **DEC-007**: Preserve each path's existing policy: the device-native/webhook path keeps writing denial audit rows with a denial reason; the ADMS and offline paths keep writing no attendance row on denial; door-only device purpose continues to decide whether an attendance row is written.
- **DEC-008**: Keep the existing field mapping — ADMS uses the payload punch timestamp, offline sync uses the captured-at time with an offline identifier and sync time, and the webhook/device-native path uses its existing device and provider metadata. No new columns and no migration.
- **DEC-009**: On an attendance write failure after access has been granted and the door released, fail open: log the failure for reconciliation, do not block the member and do not retroactively deny the punch, preserving the original door-release latency target.
- **DEC-010**: Do not backfill the eleven historical status-255 receipts. They keep their `ignored` status and `status_255` denial reason as a diagnostic record.

## Consequences

### Positive

- **POS-001**: Every verified normal punch now produces an attendance check-in, so member visits are recorded in attendance lists, dashboards and reports instead of silently disappearing.
- **POS-002**: Normalizing at the event boundary gives the ADMS push route, its `.aspx` alias and the Hikvision event path the same behavior with a single change, and leaves status `0`, status `1` and statuses `2`–`5` behavior untouched.
- **POS-003**: One shared creator makes the one-check-in-per-member-per-gym-per-day rule single-sourced, so the three biometric paths cannot drift apart.
- **POS-004**: The single-sensor auto-check-out documented in [ADR-0001](adr-0001-biometric-implementation.md) is retained: a second punch closes an open check-in, so no extra exit hardware is needed.
- **POS-005**: Consent and membership gates, denial audit rows, door-only device policy and all existing verification metadata are preserved, so access control and data-protection behavior do not change.

### Negative

- **NEG-001**: The eleven historical status-255 punch events are deliberately not backfilled; those members' visits from 17–21 November 2026 remain missing from attendance and are only detectable through their ignored receipts.
- **NEG-002**: Legacy receipts retain their original `ignored` status and `status_255` denial reason, so receipts from before this decision cannot be distinguished from new `ignored` outcomes by reason alone.
- **NEG-003**: The shared creator now owns per-path policy flags and an application-level lock, making it a central component that all three biometric paths depend on and that future paths must adopt.
- **NEG-004**: An attendance write failure after door release is logged but not retried, so reconciliation of such failures is a manual operational task.

## Alternatives Considered

### Fix the terminal firmware to emit a supported status

- **ALT-001**: **Description**: Reconfigure or update the eSSL/ZKTeco firmware so normal punches report status `0` instead of `255`.
- **ALT-002**: **Rejection Reason**: Requires fleet-wide, vendor-dependent device changes that the application does not control, and other firmware versions would keep exhibiting the difference. Normal punches are a valid protocol signal, so the server should interpret them; server-side normalization is the fix.

### Treat status 255 as an error

- **ALT-003**: **Description**: Classify `255` as an unsupported/error status and record a denied receipt rather than a check-in.
- **ALT-004**: **Rejection Reason**: A normal punch is a verified, legitimate verification, not a failure. Denying it would still produce no attendance check-in — the original user-visible defect — and would mislabel genuine visits as errors.

### Add a database unique index instead of an application-level lock

- **ALT-005**: **Description**: Enforce one attendance row per member, gym and day with a database unique index rather than a lock in the shared creator.
- **ALT-006**: **Rejection Reason**: Out of scope schema change — the spec forbids new columns, generated date columns and migrations. A unique index also cannot express the required behavior: a replaying punch must be ignored (not raise a constraint error), and an ADMS exit scan must still be able to find and close the active row. An application-level lock enforces both the dedupe and the close-existing-row semantics in one place.

## Implementation Notes

- **IMP-001**: The `255` normalization belongs in `AdmsEventService::processEvent()`, upstream of member resolution and guard checks, so both `AdmsController` and the Hikvision event path benefit.
- **IMP-002**: The shared creator takes explicit policy flags rather than inferring behavior from the caller, so each path's denial-audit and door-only rules survive the refactor unchanged.
- **IMP-003**: No migration, new column or historical backfill is required. Rollout is a code deploy; existing ignored receipts are left untouched.
- **IMP-004**: Tests assert externally observable behavior — attendance check-in rows, receipt outcomes and HTTP replies at the ADMS `cdata` endpoint — with existing check-in, webhook, offline-sync and receipt-atomicity suites as regression coverage. Tests must not assert which internal class was called or how the lock was acquired.
- **IMP-005**: Use the glossary terms *punch event*, *attendance check-in* and *normal punch* consistently in code-facing documentation and tests.

## References

- **REF-001**: [GLOSSARY.md](../../GLOSSARY.md) — definitions of *punch event*, *attendance check-in* and *normal punch*.
- **REF-002**: [ADR-0001: Biometric Hardware, Access Control, and Verification System Architecture](adr-0001-biometric-implementation.md) — the retained single-sensor auto-check-out decision.
- **REF-003**: [ADR-0004: Member Archival Lifecycle, Cryptographic Biometric Credential Erasure, and Access Revocation Architecture](adr-0004-member-archival-and-biometric-erasure-lifecycle.md) — consent, membership and erasure behavior the shared creator preserves.
- **REF-004**: Spec #365 and ticket #370 (GitHub Issues) — problem statement, implementation decisions and documentation scope.
- **REF-005**: `app/Biometrics/Services/AdmsEventService.php`, `app/Biometrics/Services/OfflineSyncService.php`, `app/Services/CheckInService.php`, `tests/Feature/AdmsProtocolTest.php`.
