# WhatsApp provider resolution

Read this before resolving a WhatsApp provider, writing provider-aware copy, or creating WhatsApp template fixtures.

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

## Files

- `app/Providers/WhatsAppProviderFactory.php` — resolution and cache.
- `app/Enums/WhatsAppProviderTypeEnum.php` — provider cases and labels.
- `app/Enums/WhatsAppTemplateStatusEnum.php` — provider-aware status descriptions.
