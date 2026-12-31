# Can Twilio edit an approved WhatsApp Content template's header/footer/media/body in place?

**Context pointer:** GitHub issue [#482](https://github.com/Hirenbhajgotar/gym-management-app/issues/482) ("Research: Can Twilio edit approved WhatsApp Content header/footer/media/body without changing name or SID?"), wayfinder map issue [#473](https://github.com/Hirenbhajgotar/gym-management-app/issues/473), decision ticket [#478](https://github.com/Hirenbhajgotar/gym-management-app/issues/478). Research date: 2026-12-31. Research only — no application code, tests, or docs in the main checkout were changed.

**Short answer: No.** On Twilio, once a Content resource has been submitted for WhatsApp approval, its body/header/footer/media are immutable on that `HX` Content SID. `PUT /v1/Content/{ContentSid}` refuses with `92010` / `92009`, and `PATCH /v1/Content/{ContentSid}/ApprovalRequests/whatsapp` changes only `bid_amount`. A content change requires a **new Content SID** (duplicate/create), re-submission for WhatsApp approval, and — because Meta/Twilio block reusing the WhatsApp approval name for 30 days — a **new approval name**. No alias, version, or name-preserving migration exists on either provider. Meta is the opposite: `POST /{TEMPLATE_ID}` edits components in place under the same template name and ID, with automatic re-review.

---

## 1. Tooling scope note (Twilio MCP)

Per the request, Twilio MCP tools were explored via Code Mode `search({ namespace: 'twilio' })`. The exposed catalog is `TwilioApiV2010--*` (Account, Message, IncomingPhoneNumber) plus `TwilioConversationsV1--*`; there are **no** `/v1/Content` Content API or ApprovalRequests tools. A read-only `TwilioApiV2010--FetchAccount` call was attempted and returned HTTP 401 `70051` ("The authorization with Key failed"), so no live account data was used. Content API facts below are therefore sourced from official Twilio documentation (`twilio.com/docs`), and Meta-side facts from Meta's `meta_devtools` MCP (`devtools_discovery` / `devtools_docs`). No mutating or live-message calls were made.

---

## 2. Meta side (baseline comparison): in-place edit, name/ID preserved

Primary sources: [Template management](https://developers.facebook.com/documentation/business-messaging/whatsapp/templates/template-management), [Template fundamentals](https://developers.facebook.com/documentation/business-messaging/whatsapp/templates/overview), [WhatsApp Cloud API — Message Template API](https://developers.facebook.com/documentation/business-messaging/whatsapp/reference/whatsapp-business-account/message-template-api).

- **Edit endpoint:** `POST https://graph.facebook.com/{VERSION}/{TEMPLATE_ID}` with `Content-Type: application/json`, `Authorization: Bearer <token>`; request body accepts `components`, `category`, `parameter_format`, `allow_category_change`, `cta_url_link_tracking_opted_out`, `message_send_ttl_seconds`, `sub_category`, `display_format`, `is_primary_device_delivery_only`. Success: `{"success": true}` (HTTP 200); errors follow Graph API `{"error": {"message": ..., "type": "OAuthException", "code": 100, "fbtrace_id": ...}}`.
- **No `name` property** exists in the edit request schema — the template name is immutable and the same numeric template `id` is retained.
- *"Only templates with an `APPROVED`, `REJECTED`, or `PAUSED` status can be edited."*
- *"You can only edit a template's category, components, or time-to-live."* *"You cannot edit individual template components; the API replaces all components with the components in the edit request payload. Include every component you want to keep, even ones you are not changing. Any component you leave out is removed."*
- *"You cannot edit the category of an approved template."*
- *"Approved templates can be edited up to 10 times in a 30-day window, or 1 time in a 24-hour window. Rejected or paused templates can be edited an unlimited number of times."*
- *"After you edit an approved or paused template, the API automatically re-approves the template unless it fails template review."* Status changes arrive via `message_template_status_update` webhooks; templates can be sent only when `APPROVED`.
- **Names / uniqueness / deletion lock:** names are `^[a-z0-9_]+$`, ≤512 chars, unique per language per Messaging account; a duplicate name for the same language on creation returns error `100` / subcode `2388024` ("Content in This Language Already Exists"). *"If you delete an approved template, you cannot create a new template with the same name for 30 days."* If a deleted template was already sent but not yet delivered, its status becomes `PENDING_DELETION` and WhatsApp attempts delivery for 30 days.
- **No version or alias field** appears in Meta's create/edit/get templates API; a send request addresses a template by `name` + `language.code` ([Template fundamentals](https://developers.facebook.com/documentation/business-messaging/whatsapp/templates/overview#parameter-formats)), so keeping the name keeps send-time references valid across an in-place edit.
- Status changes are reported through the `message_template_status_update` webhook, whose payload carries `message_template_id` and `message_template_name` ([Webhook reference](https://developers.facebook.com/documentation/business-messaging/whatsapp/webhooks/reference/message_template_status_update)); `REJECTED` explicitly notes you can edit the template to undergo review again, and `PENDING` indicates review in progress.

---

## 3. Twilio `PUT /v1/Content/{ContentSid}` — in-place edit only before approval submission

Primary sources: [Content API Public Endpoints — Edit a content template](https://www.twilio.com/docs/content/content-api-resources#edit-a-content-template), [92010: Invalid Content update](https://www.twilio.com/docs/api/errors/92010), [92009](https://www.twilio.com/docs/api/errors/92009), [63040: Template Rejected](https://www.twilio.com/docs/api/errors/63040), [Twilio API responses](https://www.twilio.com/docs/usage/twilios-response).

**Request shape** (rate limit 20 RPS per account):

```bash
PUT https://content.twilio.com/v1/Content/HXXXXXXXXXXXXXXXXXXXXXXXXXXXXXXXX
-u $TWILIO_API_KEY:$TWILIO_API_SECRET
Content-Type: application/json

{
  "friendly_name": "card_elite_status",
  "variables": { "1": "coupon_code" },
  "types": {
    "twilio/card": {
      "title": "... {{1}} ...",
      "subtitle": "To unsubscribe, reply Stop",
      "actions": [...]
    }
  }
}
```

Success returns the full Content resource (`sid` unchanged, `account_sid`, `friendly_name`, `language`, `variables`, `types`, `url`, `date_created`, `date_updated`, `links: {approval_create, approval_fetch}`).

The official OpenAPI spec ([`twilio_content_v1.yaml`](https://raw.githubusercontent.com/twilio/twilio-oai/main/spec/yaml/twilio_content_v1.yaml), `UpdateContent`) defines `ContentUpdateRequest` with `friendly_name` (string), `variables` (string→string map), `language` (string, in schema but immutable per docs), and `types` (object, required) — and exposes only six `/v1/...` paths total, with no per-content-type mutation endpoints.

**Allowed scope** — exact wording from the Content API docs and Help Center:

> *"You can edit a content template if it hasn't been submitted for approval on WhatsApp. You don't need to create a new template as editing a content template doesn't change its content SID. Updates to a content template affect only future messages that use the template; previously sent messages remain unchanged."*
>
> *"You can't edit content that you've submitted for WhatsApp approval, nor can you change its language."* ([Content API Public Endpoints](https://www.twilio.com/docs/content/content-api-resources#edit-a-content-template))

> *"It is not currently possible to make changes to a template after it has been submitted for approval to WhatsApp. Instead, we recommend users submit a new template request with the desired changes."* ([Help Center: Edit or Delete WhatsApp or Content templates](https://help.twilio.com/articles/4411939542939-Edit-or-Delete-WhatsApp-or-Content-templates))

> *"No, submitted templates cannot be edited. You must create another template with the desired changes."* ([Send WhatsApp notification messages with templates](https://www.twilio.com/docs/whatsapp/tutorial/send-whatsapp-notification-messages-templates#can-you-edit-a-template-after-submission))

So `PUT` can edit body/header/footer/media/`variables`/`friendly_name` **only before** the first `POST /v1/Content/{ContentSid}/ApprovalRequests/whatsapp`, and never `language` after creation. Once submitted — whether `received`, `pending`, `approved`, or even `rejected` — no field of `types` can be changed on that `HX` SID.

**Error codes:**

| Code | When it fires | Primary-source wording / resolution |
|---|---|---|
| **92010** ("Invalid Content update", [docs](https://www.twilio.com/docs/api/errors/92010)) | `PUT /v1/Content/{sid}` after the template has been submitted for WhatsApp approval, **or** any attempt to change `language` after creation. | *"This error occurs when you try to update a Content template after it has already been submitted for WhatsApp approval, or when you try to change its `language` after creation. If you need a different language, create a new template by duplicating the existing one and edit the copy."* Solutions: *"Make changes before you submit the template for WhatsApp approval."* |
| **92009** ("The template associated with this SID has already been submitted for approval.", [docs](https://www.twilio.com/docs/api/errors/92009)) | Submitting the same `ContentSid` for WhatsApp approval more than once (`POST .../ApprovalRequests/whatsapp`), or trying to edit an existing template instead of duplicating it first. | *"Twilio expects you to create a new template copy before making changes, because editing an existing template from the details page is not supported."* Causes: *"You made changes to an existing template instead of duplicating it first. Twilio only supports making changes by duplicating a template."* Solutions: *"Duplicate the template, make your changes in the new copy, and submit the duplicate for approval."* / *"Create a new template with a new `HX` SID before resubmitting for approval."* |
| **63040** ("Template Rejected", [docs](https://www.twilio.com/docs/api/errors/63040)) | WhatsApp rejected a submitted template or failed submission; also a **send-time** error when an outbound message matches a rejected/unsubmittable template (not an in-place edit error). | Causes include non-sequential / adjacent placeholders, body starting or ending with a placeholder, *"Template body cannot have the \n newline character"*, *"Template footer cannot have emojis or the \n newline character"*, *"Templates with Text headers cannot have emojis, asterisks, formatting markup, or the \n newline character"*, *"Templates with Media headers (video, image, document) must include a sample with their submission"*, *"Template content is identical to the content of another existing template"*, and similarity to a rejected template. Solution: *"Submit a new template that doesn't violate the above causes."* |
| **63057** ("Template Submission Rate Limit Exceeded", [docs](https://www.twilio.com/docs/errors/63057)) | Multiple approval submissions for the same template in a short period. | *"Templates should only be submitted to WhatsApp 1 time. Multiple submissions within a short period of time can cause the approval to fail."* |
| **92006** ("The Content Sid is Invalid", [docs](https://www.twilio.com/docs/errors/92006)) | Sending with a deleted/unknown `ContentSid` (relevant after replacing a template). | Confirms senders must be repointed to the new `HX` SID. |

**Response shape caveat:** Twilio's generic error envelope is `{"status": <HTTP status>, "message": ..., "code": ..., "more_info": ...}` ([Twilio API responses](https://www.twilio.com/docs/usage/twilios-response)). The official error pages and machine-readable [error-codes JSON](https://www.twilio.com/docs/api/errors/twilio-error-codes.json) publish `code`, `log_level`, `log_type`, `message`, `causes`, and `solutions`, but **do not publish an exact HTTP status** for 92009, 92010, or 63040; the Content v1 OpenAPI spec documents only success codes (`200`/`201`/`204`) plus `429` for rate limits. Treat HTTP 400 on 92010/92009 as an inference from the generic [400 Bad Request](https://www.twilio.com/docs/api/errors/400) semantics (*"The resource you are trying to modify has moved into a state that is no longer valid for that operation"*), not a documented contract.

---

## 4. `PATCH /v1/Content/{ContentSid}/ApprovalRequests/whatsapp` is strictly bid-only

Source: [Content API Public Endpoints — Update the bid amount of a template](https://www.twilio.com/docs/content/content-api-resources#update-the-bid-amount-of-a-template).

> *"After you submit a `MARKETING` template, you can change its `bid_amount` by sending a `PATCH` request. `bid_amount` is the only field you can update."*

- **Request:** `PATCH https://content.twilio.com/v1/Content/{ContentSid}/ApprovalRequests/whatsapp` with JSON body `{"bid_amount": 17000}` (required integer: *"The maximum price per 1,000 message deliveries, in the smallest unit of your WhatsApp Business Account's currency (cents for USD). Only valid for `MARKETING` templates onboarded to Max Pricing."*).
- **Rate limits:** approved templates max **100 updates/hour**, and 20 RPS per account.
- **Response:** `{"allow_category_change": true, "bid_amount": 17000, "category": "MARKETING", "content_type": "twilio/text", "name": "marketing_campaign", "rejection_reason": "", "send_ttl_seconds": null, "status": "approved"}`.

No body/header/footer/media/name/category field is accepted. For contrast, the **create-submission** endpoint `POST https://content.twilio.com/v1/Content/{ContentSid}/ApprovalRequests/whatsapp` (100 RPS) accepts `name` (required unique approval name, `^[a-z0-9_]+$`), `category` (`UTILITY|MARKETING|AUTHENTICATION`, required), optional `direct_send`, `send_ttl_seconds`, and `bid_amount`; its response is `{"category": "UTILITY", "status": "received", "rejection_reason": "", "name": "flight_replies", "content_type": "twilio/quick-reply"}`. Status is read with `GET /v1/Content/{ContentSid}/ApprovalRequests` → `{"sid": "HX...", "account_sid": "AC...", "whatsapp": {"type": "whatsapp", "name": "tree_fiddy", "category": "UTILITY", "content_type": "twilio/location", "status": "approved", "rejection_reason": "", "allow_category_change": true}, "url": "..."}`.

---

## 5. Duplicate workflow, 30-day name lock, and references

### 5.1 Duplicate requires a distinct WhatsApp approval name (30-day lock)

Primary sources: [Manage your templates with the Content Template Builder](https://www.twilio.com/docs/content/manage-your-templates-with-the-content-template-builder#duplicate-templates), [Message template approvals and statuses](https://www.twilio.com/docs/whatsapp/tutorial/message-template-approvals-statuses#revising-rejected-message-templates), [Send WhatsApp notification messages with templates](https://www.twilio.com/docs/whatsapp/tutorial/send-whatsapp-notification-messages-templates#remove-whatsapp-message-templates), [92009](https://www.twilio.com/docs/api/errors/92009), [63121](https://www.twilio.com/docs/api/errors/63121), [63052](https://www.twilio.com/docs/api/errors/63052).

- Console Details page: *"Editing templates is not supported. To make changes, use the duplicate template feature."*
- Duplicate: *"Duplicating a template allows you to create a new template with a **different name** or language and edit the new template."* ([Manage your templates](https://www.twilio.com/docs/content/manage-your-templates-with-the-content-template-builder#duplicate-templates))
- [Help Center: How do I duplicate a messaging content template?](https://help.twilio.com/articles/55716522504859): *"The copy opens ready to edit, with the name prefilled as the original name prefixed with `copy_of_`."* *"Adjust the **Template name**, language, and content as needed."* *"The copy is a brand new template with its own template SID, and it starts out unsubmitted."* *"Duplicating is the recommended path when a template has been rejected by WhatsApp, or has already been submitted and can therefore no longer be edited."*
- **Same-language replacement requires a different name.** The *"different name or language"* wording contains the only documented way a duplicate can keep a name: changing the language, which matches Meta's rule that template names are unique **per language**, not globally ([Template fundamentals](https://developers.facebook.com/documentation/business-messaging/whatsapp/templates/overview#names)). For the same language, a different `name` is mandatory.
- On rejected templates: *"Submit a new template with a different name and delete the rejected one. WhatsApp prevents reuse of the same template name for 30 days."* A duplicate-content rejection likewise says *"Modify both the template name and content before resubmitting."*
- On deleted templates: *"Per WhatsApp guidelines, you may not reuse the name of a deleted template for 30 days after deletion."*
- 63121 (Direct Send name collision) makes the same requirement explicit: *"Give the duplicate a distinct template name. The duplicate receives a new Template SID..."*
- 63052 (legacy template): *"If you need to change an existing template, duplicate it in the Content Template Builder, update the copy, and submit it again for WhatsApp approval if required."*

**Implication:** There is no supported path that keeps both the `HX` Content SID **and** the WhatsApp approval `name` while changing content. A duplicate yields a new `HX` SID; keeping the old name is blocked while the old approved/rejected template exists or within 30 days of deleting it. Twilio publishes **no dedicated error code** for 30-day name reuse in its [error dictionary](https://www.twilio.com/docs/api/errors); the upstream Meta-side creation error is `100` / subcode `2388024` ("Content in This Language Already Exists", per §2), and a content-identical duplicate can also draw `63040` at send time. Note `92009` is about reusing a **ContentSid**, not a name. The 30-day lock therefore forces a **new approval name** for any same-language content replacement, plus deletion of the old template to free the name after 30 days.

### 5.2 What happens to existing notification / broadcast references

- **Twilio side:** outbound template messages are sent with `ContentSid` (the `HX` SID) plus optional `ContentVariables` ([Content API Public Endpoints — Send a template](https://www.twilio.com/docs/content/content-api-resources#send-a-template); also [Messages resource](https://www.twilio.com/docs/messaging/api/message-resource)); *"Save the `ContentSid` returned in the API response. You will reference this SID whenever you send a message or perform other operations with the template."* There is no alias, version pointer, or name→SID redirect resource: the [official OpenAPI spec](https://raw.githubusercontent.com/twilio/twilio-oai/main/spec/yaml/twilio_content_v1.yaml) exposes only `/v1/Content`, `/v1/Content/{Sid}`, `/v1/Content/{Sid}/ApprovalRequests`, `/v1/Content/{ContentSid}/ApprovalRequests/whatsapp`, `/v1/ContentAndApprovals`, and `/v1/LegacyContent` (a historical map of legacy WABA templates to `ContentSid`, not a live alias). Replacing a template with a new `HX` SID means **every sender storing the old `ContentSid` must be repointed**, or it keeps sending the old (or deleted) approved content / fails with `92006` ("The Content Sid is Invalid"). Updates to an unsubmitted template affect only future messages; previously sent messages remain unchanged.
- **Meta side:** templates are addressed at send time by `name` + `language.code`, and `POST /{Version}/{TEMPLATE_ID}` edits components in place **without changing name or ID**, so references by name stay valid when Meta is the provider. If a template is deleted instead, WhatsApp sets in-flight undelivered messages to `PENDING_DELETION` and attempts delivery for 30 days, and the name is locked for 30 days ([Template management](https://developers.facebook.com/documentation/business-messaging/whatsapp/templates/template-management#delete-template-limitations)). No alias or version migration exists for a different name.
- **Cross-provider bottom line:** static references to a template **name** break on a Twilio replacement because the new SID needs a new name; static references to a `ContentSid` break because the SID changed. The only name-preserving in-place edit is Meta's `POST /{TEMPLATE_ID}`; Twilio requires an application-level cutover of stored template identifiers (SID + approval name) and, where relevant, notification settings keyed to the name.

### 5.3 `twilio/card`, `whatsapp/card`, `twilio/media` offer no in-place mutation after approval

These are `types` payload schemas, not separate mutable resources: [twilio/card](https://www.twilio.com/docs/content/twiliocard), [whatsapp/card](https://www.twilio.com/docs/content/whatsappcard), [twilio/media](https://www.twilio.com/docs/content/twilio-media). All are created/edited through `POST /v1/Content` and `PUT /v1/Content/{ContentSid}`, so all hit the same 92010 / 92009 immutability rule once submitted for WhatsApp approval. They also lock the approved media header category to the sample submitted: *"WhatsApp classifies approved templates into 1 of 3 types of media headers (Image, Video, Document) based on the sample that was submitted. Once the template has been approved another type of media header can't be sent using the template"* ([twilio/media](https://www.twilio.com/docs/content/twilio-media), repeated in [whatsapp/card](https://www.twilio.com/docs/content/whatsappcard) and [twilio/card](https://www.twilio.com/docs/content/twiliocard)). Even switching header media modality requires a new approved template.

---

## 6. Consequences for decision ticket #478 (local app context)

Files inspected in the main checkout (read-only): `app/Services/WhatsApp/TemplateEditContract.php`, `app/Services/Twilio/TwilioTemplateService.php`, `app/Services/Meta/MetaTemplateService.php`, `app/Notifications/WhatsAppChannel.php`, `app/Models/WhatsAppBroadcast.php`, `app/Models/BroadcastSeries.php`, `app/Filament/Admin/Resources/WhatsAppTemplateResource/Pages/EditWhatsAppTemplate.php`.

- `TemplateEditContract::EDITABLE_CONTENT_STATUSES` is `[DRAFT, REJECTED]` and `LOCKED_CONTENT_FIELDS` locks `body`, `display_name`, `category`, `variable_placeholder`, `variables`, `variable_count`; `enforceEditConstraints()` also enforces `IMMUTABLE_NAME_MESSAGE`. That contract matches **Twilio's** provider limitation, not Meta's in-place edit capability.
- `TwilioTemplateService::processTwilioSubmission()` always does `POST /v1/Content` followed by `POST /v1/Content/{sid}/ApprovalRequests/whatsapp`, then stores the new `$contentSid` in `twilio_template_sid` and sets status `PENDING`. It never calls `PUT /v1/Content/{sid}` — consistent with the finding that no in-place edit is available after approval submission.
- Local notifications pass `template_sid` / `meta_template_id` / `template_name` into `WhatsAppChannel::sendViaTemplate()`, which prefers `meta_template_id` → `template_sid` → `template_name`. Broadcasts and broadcast series store `whatsapp_template_id` (FK to `WhatsAppTemplate`) plus a `template_display_name` snapshot. A replacement Twilio template therefore requires **repointing the local `WhatsAppTemplate` row (and any snapshots/notifications keyed to its name or SID)** to the new HX SID and new approval name — there is no provider-side alias that keeps old references working.
- `NotificationTemplateAvailability::gymTemplateQuery()` looks up templates by `gym_id` **and `name`**, and `deliverableTemplateExists()` requires `APPROVED` status plus a non-empty `twilio_template_sid` (Twilio) or `meta_template_id` (Meta). `docs/adr/adr-0025-whatsapp-template-lifecycle-and-notification-gating.md` records DEC-002 (immutable name, status-scoped editing), DEC-003 (settings gate on matching name), and DEC-005 (30-day cooldown on soft-deleted name). A replacement Twilio template with a **new** name therefore fails the local notification-availability check for the old setting until that setting / reference is migrated to the new name.
- For #478, the standing decision "edits flip local status to PENDING immediately" cannot be implemented on Twilio as an in-place edit: a Twilio approved-template edit is a **create-new-SID + new-approval-name + re-submit + repoint local references** workflow (with the old SID/name locked for 30 days after deletion), whereas Meta can keep `id` and `name` via `POST /{TEMPLATE_ID}`.
