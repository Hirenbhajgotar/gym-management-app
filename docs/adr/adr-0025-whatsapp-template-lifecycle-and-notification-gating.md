---
title: "ADR-0025: WhatsApp Template Lifecycle, Provider Deletion and Notification Gating"
status: "Accepted"
date: "2026-12-16"
authors: "Hiren Bhajgotar (Maintainer), Backend Engineer"
tags: ["architecture", "decision", "whatsapp", "templates", "notifications", "deletion", "cooldown"]
supersedes: ""
superseded_by: ""
---

# ADR-0025: WhatsApp Template Lifecycle, Provider Deletion and Notification Gating

## Status

**Accepted**

Recorded after implementation for spec [#434](https://github.com/Hirenbhajgotar/gym-management-app/issues/434). This ADR captures the template lifecycle, provider deletion and notification-gating decisions introduced by tickets #435 to #444.

## Context

Default templates are global blueprints that gyms copy into their own account, while a Gym template is the provider-facing template submitted to Meta or Twilio for approval. The name is the provider-facing identifier, Meta and Twilio lock a deleted approved template name for 30 days, and provider deletion can fail permanently for disabled Meta templates. Notification settings also had no consistent relationship with whether a matching Gym template existed or whether a template was approved, so stored toggles and actual delivery could disagree.

## Decision

- **DEC-001 — Default blueprints and Gym copies**: Gym-facing pickers and import paths read one shared query that excludes soft-deleted Default blueprints. Copy creation is idempotent per gym, skips any existing name including a soft-deleted row, creates DRAFT Gym-owned copies and records a one-time `default_templates_imported_at` marker set only after a successful import. A backfill command applies the same marker and skip rules for existing active and verified accounts.
- **DEC-002 — Immutable names and provider/status-scoped editing** *(amended for Approved Meta re-approval by spec [#483](https://github.com/Hirenbhajgotar/gym-management-app/issues/483))*: A Gym template name is immutable after creation and is enforced by the shared edit contract in both the Filament edit path and `WhatsAppTemplateService::updateTemplate()`. The edit contract is provider- and status-aware:
  - Draft and Rejected templates keep their body, header, footer, media, display name and category editable on both providers.
  - Approved Meta templates unlock all content groups — body, header modality/text/media, footer, and media — together for **Re-approval**; saving a content edit submits the full template to Meta and flips local status to PENDING immediately, committing local content only after the provider edit succeeds so a failure preserves the previously Approved copy. The Meta category is immutable once the template is Approved. Pending, In Review, Disabled and Unsubmitted templates remain read-only — as do Approved Twilio templates, which cannot be edited in place and follow the duplicate-and-resubmit path.
  - Read-only templates restore every locked content field from the stored record so a tampered payload cannot change content, and the form shows matching read-only hints and the Meta re-approval note.
  - Default blueprint editing stays SuperAdmin-only; immutable names (DEC-002), notification gating (DEC-003), provider deletion (DEC-004) and the 30-day cooldown (DEC-005) remain in force.
- **DEC-003 — Notification gating**: A per-type setting controls that notification type across channels, the WhatsApp master gates only the WhatsApp channel, and email has an explicit master defaulting on. A shared availability check requires a non-deleted, gym-owned non-Default template with the matching name; non-approved templates remain selectable for the setting but WhatsApp delivery additionally requires APPROVED status, an active flag (NULL counts as active, matching `TemplateLookup`) and a non-empty provider identifier. Template status notices have a dedicated toggle, default on, delivered by mail and database only.
- **DEC-004 — Provider deletion and permanent failures**: Deleting a Gym template switches off the matching notification setting, soft-deletes the local row and queues provider deletion with bounded retries. A shared permanent-failure marker (`provider_deletion_permanent_failure_at` and reason) stops retries and limits administrator notification to the first failure; transient failures stay unmarked for retry. Cleanup routes by the row's stored provider identifier rather than the gym's current provider, deletes Meta templates with `name` and `hsm_id` as DELETE query parameters, treats unresolved other-provider identifiers as permanent failures, and force-deletes locally only after provider success or when no provider identifier exists.
- **DEC-005 — 30-day cooldown**: Soft-deleted rows are retained for 30 days and double as the name-cooldown guard consulted by creation, manual import, SuperAdmin push and provider sync. After 30 days the name is reusable even before cleanup runs. Cleanup uses the same 30-day threshold.
- **DEC-006 — Provider deletion reconciliation**: Deletion status reported by the existing webhook and sync seams converges on the same deletion orchestration; non-deletion status changes keep their existing mapping and do not switch off settings.

## Consequences

### Positive

- **POS-001**: Blueprint deletion, Gym edits and provider deletion cannot silently diverge from Meta or Twilio state.
- **POS-002**: Disabled Meta templates stop looping and notify administrators once.
- **POS-003**: Notification settings and WhatsApp delivery share one availability reason and one active/identifier predicate.
- **POS-004**: The queue worker consumes the templates queue by default, so activation imports run under the documented worker command.

### Negative

- **NEG-001**: The name-cooldown guard depends on soft-deleted rows surviving for 30 days; cleanup and cooldown boundaries can differ by one scheduled run.
- **NEG-002**: Permanent provider deletion failures leave the local row soft-deleted until manual intervention, by design.

## Alternatives Considered

### Retry permanent provider failures forever

- **ALT-001**: **Description**: Keep cleanup retrying every trashed row each day and notify on every failure.
- **ALT-002**: **Rejection Reason**: A disabled Meta template can never be deleted and would notify administrators daily forever. Persisting a marker is required to stop the loop.

### Route cleanup by the gym's current provider

- **ALT-003**: **Description**: Select Meta or Twilio from the gym's current account configuration.
- **ALT-004**: **Rejection Reason**: A gym that switched providers would report success for a blank identifier and force-delete the local row while the old provider template remains orphaned.

### Gate WhatsApp delivery through a second availability rule

- **ALT-005**: **Description**: Restate the approved/active/identifier predicate at the send site.
- **ALT-006**: **Rejection Reason**: The UI hint and send-time gate would drift. One shared reason function drives both.

## References

- **REF-001**: [ADR-0023](adr-0023-broadcast-composer-and-send-flow.md), provider-agnostic template selection and scoped Filament styling.
- **REF-002**: [ADR-0024](adr-0024-recurring-broadcast-schedules-and-provider-limits.md), provider limits and queue-driven background jobs.
- **REF-003**: `GLOSSARY.md`, Default template and Gym template vocabulary.
