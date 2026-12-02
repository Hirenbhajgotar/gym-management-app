---
title: "ADR-0020: Configurable Terminal Admin Privilege with Default 14"
status: "Accepted"
date: "2026-11-28"
authors: "Hiren Bhajgotar (Maintainer), Backend Engineer"
tags: ["architecture", "decision", "biometrics", "adms", "privilege", "enrollment", "staff"]
supersedes: "docs/adr/adr-0013-biometric-adms-userinfo-clean-wire-format-and-name-persistence.md (terminal admin privilege value only; clean wire format and name persistence remain in force)"
superseded_by: ""
---

# ADR-0020: Configurable Terminal Admin Privilege with Default 14

## Status

**Accepted**

This ADR supersedes [ADR-0013](adr-0013-biometric-adms-userinfo-clean-wire-format-and-name-persistence.md) **only for the terminal privilege value**. ADR-0013's canonical `USERINFO` wire format, its rejection of empty and access-control tokens, and its name-persistence behavior remain in force, as does normal-user privilege for member and existing trainer credentials. Recorded before implementation as required by spec [#382](https://github.com/Hirenbhajgotar/gym-management-app/issues/382) and this documentation slice, ticket [#383](https://github.com/Hirenbhajgotar/gym-management-app/issues/383).

## Context

[ADR-0013](adr-0013-biometric-adms-userinfo-clean-wire-format-and-name-persistence.md) fixed a terminal defect in which an enrollment command wiped a member's display name. It established the clean wire format — uppercase `USERINFO`, uppercase `PIN`, PascalCase `Name`, full `Privilege=` keyword, no empty `Passwd=`/`Card=` tokens and no `Grp=`/`TZ=` tokens — and set the privilege to `0`, the normal-user value. Its legacy `user` schema counterpart emits `Pri=0`. That decision is correct for members, who only need to punch attendance.

Spec #382 introduces **terminal admin privilege**: the elevated privilege granted to a staff member's biometric credential on a terminal, enabling administrative functions at the terminal and distinct from the app roles of manager, receptionist and trainer. A manager enrolled with privilege `0` cannot perform those terminal functions. The value cannot be a single hard-coded number either, because the gym fleet mixes terminal models and firmware that interpret the privilege field differently. The spec therefore requires the value to be configurable per device with a default of `14`, and requires every grant, revocation and credential change to be audited in the **ADMS command ledger**.

The existing code emits `Privilege=0` and `Pri=0` from `AdmsDeviceCommand::userCommandString()`. [ADR-0016](adr-0016-per-gym-adms-credential-deletion-buffer-setting.md) already established the per-device setting pattern for credential deletion buffers, so privilege belongs in the same kind of device-scoped configuration rather than in a new global constant. Enrollment, consent, prefixed staff PINs and offboarding are implemented in #390; this ADR records the privilege decision before that code exists. No schema, migration or feature code belongs to this ticket.

## Decision

- **DEC-001**: Replace the fixed normal-user privilege with a **terminal admin privilege** that is configurable per device and defaults to `14` when a device has no explicit value. The configured value is emitted as `Privilege=<value>` in the canonical `USERINFO` command and as `Pri=<value>` for the legacy `user` table schema.
- **DEC-002**: Supersede ADR-0013 **only for the privilege value**. Keep the canonical wire format, delimiter sanitization, omission of `Passwd=`, `Card=`, `Grp=` and `TZ=`, and the name-persistence fix exactly as decided there. Member and existing trainer credential grants retain normal-user privilege `0`; the configurable elevated value applies to staff credentials.
- **DEC-003**: Store the privilege setting on the device configuration, scoped to the device's gym, following the per-device setting precedent of [ADR-0016](adr-0016-per-gym-adms-credential-deletion-buffer-setting.md). Do not introduce a second global setting or change the wire table enum: `USERINFO` and legacy `user` resolution stay as they are.
- **DEC-004**: Record every privilege grant, revocation and credential change in the **ADMS command ledger**, with enough outcome detail to reconstruct who held elevated terminal access and when. Consent withdrawal revokes both the biometric credential and the terminal admin privilege; offboarding revokes both while preserving the staff member's attendance history.
- **DEC-005**: Use a prefixed terminal PIN for staff credentials so a staff privilege grant cannot collide with a member ID. Member PIN behavior is unchanged; the enrollment and consent mechanics for the prefix are delivered in #390.
- **DEC-006**: Add no new broadcast event, channel or listener, and no new audit transport: the existing ledger and the after-commit attendance observer remain the write-effect seams. This ticket changes no schema, migration or feature code; implementation is staged in #390.

## Consequences

### Positive

- **POS-001**: Staff enrolled with the default privilege `14` can perform administrative functions at the terminal, which privilege `0` could not provide.
- **POS-002**: Per-device configuration supports mixed terminal fleets without a code change, and the default gives sensible behavior before any gym configures a value.
- **POS-003**: Member, trainer and staff commands keep the clean wire format that fixed the name-wipe defect, so enabling terminal admin privilege does not reintroduce that regression.
- **POS-004**: Ledger entries for each grant and revocation make elevated device access accountable and auditable after offboarding or consent withdrawal.

### Negative

- **NEG-001**: A wrongly configured device value could grant more terminal access than intended; gyms must set the value deliberately for fleets that deviate from `14`.
- **NEG-002**: The legacy `user` schema still uses the abbreviated `Pri=` token, so both token spellings must carry the configured value and both must be covered by wire-format tests.
- **NEG-003**: Revoking a credential now has two effects to verify — the template and the privilege — so a partial revocation is a possible failure mode that audit review must catch.

## Alternatives Considered

### Keep the fixed normal-user privilege

- **ALT-001**: **Description**: Continue emitting `Privilege=0` for every enrollment, as ADR-0013 decided.
- **ALT-002**: **Rejection Reason**: A staff member with normal-user privilege cannot perform terminal administrative functions, which is the capability spec #382 requires.

### Hard-code privilege 14 globally

- **ALT-003**: **Description**: Replace `0` with a single hard-coded `14` for all enrollments and all devices.
- **ALT-004**: **Rejection Reason**: Terminal models and firmware interpret the field differently, so a fleet-wide constant cannot support mixed hardware; the spec requires per-device configuration with `14` only as the default.

### Add new wire tokens or a new audit channel

- **ALT-005**: **Description**: Extend the `USERINFO` command with extra access-control tokens and introduce a dedicated privilege-audit broadcast.
- **ALT-006**: **Rejection Reason**: ADR-0013 showed that speculative `Grp=`/`TZ=` tokens corrupt the terminal's user record, and the **ADMS command ledger** already records commands and outcomes. Neither addition is needed to grant or audit the privilege.

## Implementation Notes

- **IMP-001**: This ticket is documentation only: no schema, migration or feature code changes. The privilege setting, enrollment changes and audit entries are delivered in #390.
- **IMP-002**: Wire-format and sanitizer tests assert the exact emitted strings (`Privilege=14` by default, `Pri=<value>` for legacy devices) and must keep asserting that empty and access-control tokens are absent.
- **IMP-003**: Use the glossary terms *Staff member*, *Terminal admin privilege*, *Attendance session* and *ADMS command ledger* consistently in code-facing documentation and tests.
- **IMP-004**: Credential withdrawal tests must verify that both the credential and the elevated privilege are removed while attendance history remains readable.

## References

- **REF-001**: [GLOSSARY.md](../../GLOSSARY.md) — definitions of *Staff member*, *Terminal admin privilege* and *ADMS command ledger*.
- **REF-002**: [ADR-0013: Biometric ADMS USERINFO Clean Wire Format and Name Persistence](adr-0013-biometric-adms-userinfo-clean-wire-format-and-name-persistence.md) — superseded for the privilege value only; wire format and name persistence remain in force.
- **REF-003**: [ADR-0016: Per-Gym ADMS Credential Deletion Buffer Setting](adr-0016-per-gym-adms-credential-deletion-buffer-setting.md) — the per-device setting precedent.
- **REF-004**: [ADR-0019: Staff Attendance Sessions and the One-Check-In-Per-Day Supersession for Staff](adr-0019-staff-attendance-sessions.md) — the staff attendance decision this privilege supports.
- **REF-005**: GitHub issues [#382](https://github.com/Hirenbhajgotar/gym-management-app/issues/382) (spec) and [#383](https://github.com/Hirenbhajgotar/gym-management-app/issues/383) (this ADR slice).
- **REF-006**: `app/Models/AdmsDeviceCommand.php`, `app/Enums/AdmsUserTableEnum.php`, `app/Filament/Admin/Actions/EnrollBiometricAction.php`, `app/Http/Controllers/Api/BiometricEnrollController.php`, `tests/Unit/Biometrics/AdmsDeviceCommandWireFormatTest.php`.
