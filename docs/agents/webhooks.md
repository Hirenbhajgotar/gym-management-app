# Provider webhooks

Read this before adding or changing a webhook for Meta, Twilio, Razorpay or a lead provider.

## Review checklist

- **Bind authentication to the resource's tenant.** A valid signature from tenant A must never authorise a callback for tenant B's message, order or lead. Resolve the owning tenant from the payload's identifier first, then accept only the master token or that tenant's token. Add a negative test where another tenant's token is rejected.
- **Validate the payload shape before queueing.** A correctly signed body that carries no actionable event should be acknowledged without dispatching a job. Do not treat "the envelope has an `entry` key" as shape validation.
- **Make writes atomic and idempotent.** When a callback updates two records (for example a recipient and a usage log), wrap the writes in one transaction. Duplicate and out-of-order events must change nothing; define the ordering rank explicitly.
- **Never log secrets.** Do not log verify tokens, signatures, auth tokens or raw message bodies. Mask provider message ids and phone numbers.
- **Rate-limit public routes.** Use a generous per-IP global limit plus an invalid-signature-only limit, so legitimate provider bursts are not throttled by the abuse counter.
- **Queue the work.** Verify the signature, dispatch a job and return a fast 2xx. Do not make the provider wait on database writes.

## Required tests

At the webhook HTTP seam, cover:

1. Valid signature updates the expected records.
2. Missing and invalid signatures are rejected.
3. Another tenant's token cannot authorise the callback.
4. Duplicate events are harmless.
5. Out-of-order events do not downgrade state.
6. Inbound-only or malformed signed payloads are acknowledged without work.
7. Unknown provider ids are acknowledged and logged with the id masked.

## Existing implementation

The WhatsApp ingestion path is the reference: `App\Services\WhatsApp\DeliveryStatusIngestion`, `App\Services\WhatsApp\MetaWebhookPayload`, `App\Services\WhatsApp\WebhookAbuseLimiter`, and the Meta/Twilio webhook controllers. ADR-0022 records the decisions.
