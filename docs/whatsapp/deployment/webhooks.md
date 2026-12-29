# WhatsApp webhook deployment checklist

## Meta App Dashboard

1. **Callback URL**: `https://<your-domain>/api/webhooks/whatsapp/templates-status`
   - Keep the `templates-status` path. It handles both template-status events and `field: messages` delivery statuses. Switching to `/api/webhooks/whatsapp/messages` would lose template-status events, because that endpoint only ingests delivery statuses.
2. **Verify token**: must equal the live `META_WHATSAPP_WEBHOOK_VERIFY_TOKEN`.
3. **Webhook fields**: subscribe to `messages`. Also subscribe to `message_template_status_update` if template status changes matter.
4. **App secret**: the live `META_APP_SECRET` must be set; it validates `X-Hub-Signature-256`.

## Environment

```dotenv
META_APP_SECRET=
META_WHATSAPP_WEBHOOK_VERIFY_TOKEN=
META_WEBHOOK_DELIVERY_STATUS_SUBSCRIBED=false
WHATSAPP_WEBHOOK_THROTTLE_PER_MINUTE=600
WHATSAPP_WEBHOOK_INVALID_THROTTLE_PER_MINUTE=20
```

Set `META_WEBHOOK_DELIVERY_STATUS_SUBSCRIBED=true` only after subscribing to the `messages` field in the Meta App Dashboard. Leave it unset until the subscription status is recorded; `whatsapp:webhook-health` reports whether the operator record is subscribed, explicitly not subscribed, or not recorded. The app cannot query the subscription state from Meta.

## Verify

```bash
php artisan whatsapp:webhook-health
php artisan whatsapp:webhook-health --check
```

`--check` performs the same GET verification Meta does and compares the returned challenge. Run it against the public URL, not `127.0.0.1`.

## Troubleshooting

| Response | Cause |
|----------|-------|
| `500` on POST | `META_APP_SECRET` is missing on the live server. |
| `403` on GET verification | Verify token mismatch or `META_WHATSAPP_WEBHOOK_VERIFY_TOKEN` is missing. |
| `401` on POST | Signature mismatch; usually a different app secret or a proxy rewriting the request body. |
| `429` | The per-IP global limit or the invalid-signature limit was exceeded. Correctly signed provider bursts do not count against the invalid-signature limit. |
| No delivery statuses at all | The Meta app is not subscribed to the `messages` field, or the callback URL points at a different endpoint. |
