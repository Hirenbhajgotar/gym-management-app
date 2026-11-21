---
title: "ADR-0016: Per-Gym ADMS Credential Deletion Buffer Setting"
status: "Proposed"
date: "2026-11-21"
authors: "Hiren Bhajgotar (Maintainer), Backend Engineer"
tags: ["architecture", "decision", "biometric", "adms", "multitenancy", "settings"]
supersedes: ""
superseded_by: ""
---

# ADR-0016: Per-Gym ADMS Credential Deletion Buffer Setting

## Status

**Proposed**

## Context

`App\Console\Commands\CleanupExpiredDeviceMembers` de-provisions biometric credentials for expired and archived members. Its cutoff is the sum of two grace values: the gym's membership access grace and an ADMS hardware deletion buffer.

Before this decision, the access grace was already tenant-configurable through `gym.settings.grace_period_days` (fallback `subscription.grace_period_days`, 7 days), but the hardware deletion buffer was read once from the global `config('biometrics.adms.expired_member_grace_days', 10)` before the per-gym loop (`CleanupExpiredDeviceMembers.php`, former line 36). In a multi-tenant application this meant every gym shared one erasure-timing policy, and an operator had no way to shorten or extend the delay between losing access and having a fingerprint physically erased from a terminal.

Both settings were also presented under near-identical labels in the Filament settings page — "Grace Period (Days)" and "Expired Member Grace Period (Days)" — which made it unclear which value governed entry access and which governed credential removal.

The required behavior is: each gym controls its own hardware deletion buffer; the config value remains only as a default for gyms that have never saved the setting; and the two fields are labelled so their distinct purposes are obvious.

## Decision

- **DEC-001**: Add `expired_member_grace_days` as a `GymSetting` key, exposed as a numeric field in `App\Filament\Admin\Pages\GymSettings` immediately beside `grace_period_days`.
- **DEC-002**: Read `expired_member_grace_days` from `$gym->settings` inside the per-gym loop of `CleanupExpiredDeviceMembers`, keeping `config('biometrics.adms.expired_member_grace_days', 10)` solely as a fallback when the gym has no saved row.
- **DEC-003**: Share the lookup with `grace_period_days` through a private `numericSetting(Gym $gym, string $key, int $fallback): int` helper so both grace values use identical type handling and fallback semantics.
- **DEC-004**: Relabel the fields to "Membership Access Grace (Days)" (entry access after expiry) and "Biometric Credential Deletion Delay (Days)" (terminal erasure after access is already blocked), with helper text stating that access ends at the first value and the second only delays physical removal.
- **DEC-005**: Pin the override with a feature test proving a gym's `expired_member_grace_days = 0` changes the sweep outcome relative to the config default of 10.
- **DEC-006**: Update `docs/biometric/feature/biometric-adms-push-protocol.md` so the three-layer grace formula names the new setting as the source and the config value as fallback.

## Consequences

### Positive

- **POS-001**: Gym owners can set erasure timing per tenant instead of sharing one global value.
- **POS-002**: Gyms that never save the new setting keep the previous 10-day behavior, so the change is backward compatible.
- **POS-003**: Both grace values are resolved through one helper, removing duplicated numeric/fallback logic from the command.
- **POS-004**: The labels and helper text make the access-grace vs. deletion-delay distinction self-explanatory in the settings UI.

### Negative

- **NEG-001**: `config('biometrics.adms.expired_member_grace_days')` is no longer the effective runtime value. Operators who previously tuned it via `ADMS_EXPIRED_GRACE_DAYS` must now set the value per gym; the env var only seeds the form default and the missing-row fallback.
- **NEG-002**: The default is materialised in `GymSettings` from config at render time, not backfilled into existing rows, so a gym's effective value is implicit until it saves settings.
- **NEG-003**: Adding a key to the settings form adds one more persisted field to the generic `key`/`value`/`type` table, with no dedicated schema constraint on the numeric range beyond the form's `minValue(0)`.

## Alternatives Considered

### Keep the global config value

- **ALT-001**: **Description**: Continue reading `biometrics.adms.expired_member_grace_days` once before the gym loop.
- **ALT-002**: **Rejection Reason**: Contradicts the multi-tenant model — all gyms would keep sharing one erasure policy, which was the problem to solve.

### Reuse the existing `grace_period_days` setting for both purposes

- **ALT-003**: **Description**: Derive the hardware buffer from the same gym setting instead of adding a new key.
- **ALT-004**: **Rejection Reason**: The two values are independent controls — one ends access, the other schedules physical erasure. Sharing a key would remove that control and recreate the labelling confusion at the data level.

### Hardcode the buffer in the command

- **ALT-005**: **Description**: Replace the config read with a fixed constant.
- **ALT-006**: **Rejection Reason**: Removes all operator control and breaks the existing deployment default of 10 days.

## Implementation Notes

- **IMP-001**: `GymSetting::value` is cast by its `type`; `is_numeric()` on the cast value keeps string, integer, and float rows working and falls back for null or non-numeric rows.
- **IMP-002**: No migration or data backfill is required. Rollout is a code deploy; existing gyms use the fallback until they save settings.
- **IMP-003**: Success criteria: `tests/Feature/CleanupExpiredDeviceMembersTest.php` passes, including the new `test_cleanup_respects_gym_expired_member_grace_period_setting`, and the existing fallback-based grace tests stay green.
- **IMP-004**: When adding further per-gym numeric settings, route them through `numericSetting()` rather than duplicating the firstWhere/cast/fallback sequence.

## References

- **REF-001**: `app/Console/Commands/CleanupExpiredDeviceMembers.php`, `app/Filament/Admin/Pages/GymSettings.php`, `app/Models/GymSetting.php`.
- **REF-002**: `tests/Feature/CleanupExpiredDeviceMembersTest.php`.
- **REF-003**: [Biometric ADMS push protocol](../biometric/feature/biometric-adms-push-protocol.md), grace-period formula section.
- **REF-004**: [ADR-004: ADMS push protocol and lifecycle](../biometric/architecture/ADR-004-adms-push-protocol-and-lifecycle.md), which establishes the three-layer grace model this decision adjusts.
