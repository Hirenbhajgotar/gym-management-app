# WABA Verification Notification & Oscillation Fix

**Date:** 2026-12-30  
**Size:** Small change  
**Status:** Draft (awaiting approval)

## Intent & Why

Max's Gym (`fluxfitness.in`) received 77 notifications repeatedly flipping `WABA verification: Verified → Not Verified` and `Not Verified → Verified` even after PR #465 (`dd7b92c1`, ADR-0026) merged.

The notification and email exist so that:
1. When Meta finishes reviewing a newly connected WABA and marks it **Verified**, the tenant knows messages can actually be delivered.
2. If Meta itself marks the account **Not Verified / Rejected / Expired / Failed**, the tenant is informed so they can fix the issue instead of silently dropping messages.

## Goals, Non-Goals & Anti-Goals

- **Goals:**
  - Notify tenant staff (owner: email + database; active owners, managers, receptionists: database) when `verification_status` moves to `VERIFIED`, `NOT_VERIFIED`, `REJECTED`, `EXPIRED`, or `FAILED`.
  - Prevent repeated oscillation spam when Meta or sync jobs flip verification status back and forth.
  - Record the exact writer source (`sync_waba_status` vs `webhook`) and raw Meta status in logs on every accepted verification write so any future Meta-side flip is immediately diagnosable.
  - Fix `MetaWabaService::persistWabaConnection()` so `verified_at` is only stamped when the mapped status is `VERIFIED`.
  - Fix raw markdown asterisks (`**WABA verification:**`) showing literally in the Filament database notification body.
  - Verify production (`fluxfitness.in`) queue worker / OPcache state after PR #465 deploy.
- **Non-Goals:**
  - No database migration or new columns.
  - No changes to other account-state notification fields (`status`, `waba_name`, `provider_messaging_limit_tier`, `quality_rating`, etc.).
  - No changes to ADR-0026's ownership rule (Meta's `business_verification_status` / `PARTNER_CLIENT_CERTIFICATION_STATUS_UPDATE` remains the sole authority for WABA verification).
- **Anti-Goals:**
  - Do not suppress genuine Meta-reported `NOT_VERIFIED`, `REJECTED`, `EXPIRED`, or `FAILED` alerts.
  - Do not reintroduce auto-verification during phone registration or welcome-credit claims.

## Constraints

- PHP 8.2, Laravel 12, `declare(strict_types=1);`, explicit return types.
- No schema changes.
- Keep `composer check` and focused PHPUnit tests green (run inside Docker per `AGENTS.md`).
- Leave changes in the working tree; do not commit/push without explicit user approval.

## Approaches Considered

1. **Approach 1 — Notification rule refinement + bug fixes + source logging (Picked)**
   - Keep Meta's state authoritative in the DB, tighten which `verification_status` transitions notify (`VERIFIED`, `NOT_VERIFIED`, `REJECTED`, `EXPIRED`, `FAILED`), add a cache-backed per-gym cooldown against rapid flip spam, log every accepted verification write with its source and raw Meta value, fix `verified_at`, and fix the literal `**` markdown in database notifications.
   - *Trade-off:* Zero migration, minimal diff, alerts tenants on both approval and real problems, while capping noise if Meta flaps.
2. **Approach 2 — Once-only "Verified" notification gate**
   - Add a persisted flag/timestamp so a gym receives the `Verified` email/notification at most once.
   - *Trade-off:* Requires schema/state changes and would miss legitimate revoke → re-verify notifications. Rejected.
3. **Approach 3 — Production diagnostic first, code later**
   - Only inspect `fluxfitness.in` logs/worker before designing any change.
   - *Trade-off:* Delays fixing the known bugs (`verified_at`, literal `**`, missing source logging, no flap guard). Incorporated instead as a parallel ops verification step.

## Design

1. **Transition filtering & anti-flap guard**
   - In `app/Services/WhatsApp/WhatsAppStateChangeDiff.php`:
     - Only emit a `verification_status` change when the new status is one of the actionable values: `VERIFIED`, `NOT_VERIFIED`, `REJECTED`, `EXPIRED`, `FAILED`.
     - Ignore non-actionable intermediate flips (e.g. `pending → in_review`).
   - In `app/Jobs/NotifyWhatsAppAccountStateChanges.php` (or a small helper right inside the job):
     - Apply a cache-backed cooldown for `verification_status` notifications (my call: **6 hours per gym + target status**, e.g. `whatsapp:state_notify:{gym_id}:verification:{target_status}`) so a rapid oscillation cannot flood the panel with 77 duplicate alerts while still alerting the very first time an account moves to `VERIFIED` or to `NOT_VERIFIED`/`REJECTED`/`EXPIRED`/`FAILED`.
     - Note: non-`verification_status` changes in the same dispatch are unaffected.
2. **Clean notification body formatting**
   - In `app/Notifications/WhatsAppAccountStateChangedNotification.php`:
     - Keep markdown formatting (`**Label:** prev → curr`) in `toMail()`.
     - Use plain text (`Label: prev → curr`) in `toDatabase()` so Filament's notification drawer does not show literal `**` asterisks.
3. **Accurate `verified_at` on manual connect**
   - In `app/Services/Meta/MetaWabaService.php` (`persistWabaConnection()`):
     - Only set `'verified_at' => now()` when the mapped verification status is `WhatsAppAccountVerificationStatusEnum::VERIFIED`.
4. **Source logging for future diagnosis**
   - Log a concise info entry whenever `verification_status` actually changes in:
     - `app/Jobs/SyncWabaStatus.php` (`source: 'sync_waba_status'`, raw `business_verification_status`, previous, current, account/waba masked IDs)
     - `app/Services/WhatsApp/MetaAccountStateIngestion.php` (`source: 'webhook'`, raw event value, previous, current, account/waba masked IDs)
5. **Production ops check (manual verification step)**
   - After deploy on `fluxfitness.in`, confirm queue workers are restarted and OPcache is reset (`bash scripts/opcache-reset.sh` or production equivalent), then inspect `WABA status synced successfully` logs for Max's Gym to verify whether the `16 hours ago` flip came from stale worker bytecode or alternating Meta values.

## Left to the Builder

- Exact PHPUnit test cases covering:
  - `VERIFIED` notifies (mail + database for owner, database for staff).
  - `NOT_VERIFIED` / `REJECTED` / `EXPIRED` / `FAILED` notify.
  - `PENDING` / `IN_REVIEW` do not emit verification notifications.
  - Repeated same target status within the 6-hour cooldown is suppressed, while a different target status still fires once.
  - `toDatabase()` body contains no `**` asterisks; `toMail()` keeps formatting.
  - `persistWabaConnection()` leaves `verified_at` unset when Meta status is not `VERIFIED`.
- Whether to log source inside `WhatsAppAccountStateChangeObserver` or directly in `SyncWabaStatus` + `MetaAccountStateIngestion` (direct is clearer because the raw Meta value is only available there).
