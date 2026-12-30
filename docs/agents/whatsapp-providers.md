# WhatsApp provider resolution

Read this before resolving a WhatsApp provider, writing provider-aware copy, creating WhatsApp template fixtures, or diagnosing WhatsApp delivery status and reconciliation skips.

## Resolution ladder

1. Template row identifiers: `meta_template_id` → Meta (`waba`), `twilio_template_sid` → Twilio.
2. Row carries both identifiers: the caller-supplied fallback (the tenant provider prefetched once per render), otherwise `WhatsAppProviderFactory::getProviderForGym($gymId)`.
3. Row carries neither identifier: `providerTypeForTemplate()` returns `null`; the caller falls back to the tenant provider from `getProviderForGym($gymId)`.
4. Tenant provider: `whatsapp_accounts.provider_type` for the gym, cached with `Cache::flexible()` (1 day minimum, 1 week maximum). No account or no `provider_type` falls back to `config('services.whatsapp.default_provider')`, defaulting to Meta.

`WhatsAppProviderFactory::providerTypeForTemplate()` implements steps 1–3; `getProviderForGym()` implements step 4. Call `invalidateProviderCache($gymId)` after changing a gym's `provider_type`.

## Performance rule

Resolve the tenant provider once per table render and pass it into row closures. A `description()` or `formatStateUsing()` closure that calls `getProviderForGym()` runs once per row. See "Table closures stay query-free" in `CODING_STANDARDS.md` and the query-count test in `tests/Feature/Filament/WhatsAppTemplateDraftApprovalTest.php`.

## Test fixture gotcha

`WhatsAppTemplateFactory` sets `meta_template_id` to a fake UUID by default. Twilio fixtures must set `meta_template_id => null`, otherwise the row resolves as Meta regardless of the gym's provider.

## Delivery-status diagnosis

When `delivered_at` stays null or `whatsapp:reconcile-delivery-status` skips rows, run these in order before reading provider code:

1. `php artisan whatsapp:webhook-health --meta` — callback reachability, `messages` field subscription, WABA app subscription (`META WABA SUBSCRIPTION`; `NOT SUBSCRIBED` means the gym's WABA is not subscribed to `services.meta.app_id` via `POST /{waba_id}/subscribed_apps`, even when the app-level webhook field is enabled - fix with `php artisan whatsapp:subscribe-wabas --execute --gym=<id>`), masked Meta phone verification (`EXPIRED` lets Meta accept sends without delivering them, so no delivery webhook or `message_history` entry appears; re-verify with `request_code`/`verify_code` then `/register`), `name_status`, `message_history` availability, and token scopes. The check is read-only and does not update `whatsapp_accounts.webhook_subscribed_at`.
2. Reconciliation's `Skipped by reason:` breakdown — `unknown_message_id` means Meta has no history for the configured phone number; `provider_api_error` with `getaddrinfo` means a hostname such as `REDIS_HOST=redis` does not resolve where the command runs (use `docker-compose exec -T app` on Windows).
3. Treat `wamid` as an opaque provider id: never decode it to infer a sender or recipient phone number. The sending phone is `MetaContext::getPhoneNumberId()`.
4. Decisions and command contracts: `docs/adr/adr-0026-waba-verification-ownership-and-delivery-status-reconciliation.md` and `docs/whatsapp/feature/whatsapp-services-controllers-commands.md` (Reconcile and Health sections).

## Files

- `app/Providers/WhatsAppProviderFactory.php` — resolution and cache.
- `app/Enums/WhatsAppProviderTypeEnum.php` — provider cases and labels.
- `app/Enums/WhatsAppTemplateStatusEnum.php` — provider-aware status descriptions.
