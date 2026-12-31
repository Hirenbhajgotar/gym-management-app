# Exact Meta & Twilio API Contracts: Headers, Footers, Media, Formatting, and Approved-Template Edits

**Context pointer:** GitHub issue [#474](https://github.com/Hirenbhajgotar/gym-management-app/issues/474) ("Research: Exact Meta and Twilio API contracts for headers, footers, media, formatting, and approved-template edits"), wayfinder map issue #473. Research date: 2026-12-31. Findings only — no application code, tests, or docs were changed.

Sources were read from Meta's `meta_devtools` MCP (`devtools_discovery` / `devtools_docs`) and official Twilio documentation (`twilio.com/docs`). Every limit below is quoted or closely paraphrased from the linked primary page.

---

## 1. Meta Cloud API — template creation and components

**Endpoints** ([WhatsApp Cloud API — Message Template API](https://developers.facebook.com/documentation/business-messaging/whatsapp/reference/whatsapp-business-account/message-template-api)):

- `POST /{Version}/{WABA-ID}/message_templates` — Create Message Template. Required body: `name`, `language`, `category`; optional `parameter_format`, `components`, `message_send_ttl_seconds`, `allow_category_change`, `sub_category`, `display_format`, `cta_url_link_tracking_opted_out`, `library_template_name`, etc. Auth: `Authorization: Bearer <token>`. Success returns `{"id": "<TEMPLATE_ID>", "status": "PENDING", "category": "..."}`; up to 100 templates/hour per Messaging account ([Template fundamentals](https://developers.facebook.com/documentation/business-messaging/whatsapp/templates/overview)).
- `GET /{Version}/{WABA-ID}/message_templates?fields=name,category,status&status=approved` — list/filter templates.
- `GET /{Version}/{TEMPLATE_ID}?fields=status` — read status at any time.
- `POST /{Version}/{TEMPLATE_ID}` — Edit Message Template (see §4).

**Component schema** (same Message Template API reference, `#object-components-4`): `type` ∈ `BODY | BUTTONS | CAROUSEL | FOOTER | HEADER | LIMITED_TIME_OFFER`, `text`, `format` ∈ `DOCUMENT | IMAGE | LOCATION | TEXT | VIDEO`, `buttons`, `example` with `header_text` (`array of string`), `header_handle` (`array of string`), `body_text` (`array of array of string`). Named-parameter examples are documented on the components guide (`header_text_named_params`, `body_text_named_params`).

### Header (`HEADER`, optional, one per template)

Source: [Template components](https://developers.facebook.com/documentation/business-messaging/whatsapp/templates/components), [Template media](https://developers.facebook.com/documentation/business-messaging/whatsapp/templates/template-media), [Utility templates](https://developers.facebook.com/documentation/business-messaging/whatsapp/templates/utility-templates/utility-templates).

**TEXT header** — *"Each template may include only one text header. Do not use Markdown special characters in this component. Text headers support 1 parameter."* *"Maximum 60 characters."* Example value required if the text contains a parameter:

```json
{ "type": "HEADER", "format": "TEXT", "text": "Our {{1}} is on!",
  "example": { "header_text": ["Summer Sale"] } }
```
Named form uses `"example": { "header_text_named_params": [{"param_name": "<NAME>", "example": "<VALUE>"}] }` (e.g. `Our new sale starts {{sale_start_date}}!`).

**Media header (`IMAGE`, `VIDEO`, `DOCUMENT`, and `GIF` for Marketing Messages API)** — *"You must upload all media with the Resumable Upload API."* Identical syntax for all media types; `example.header_handle` is an **array containing the uploaded handle** (e.g. `"4::aW..."`, `"4::YX..."`):

```json
{ "type": "HEADER", "format": "IMAGE",
  "example": { "header_handle": ["4::aW..."] } }
```
Utility templates' request-parameter table gives `<HEADER_ASSET_HANDLE>` *"Maximum 60 characters"* in one example but shows much longer real handles (`4::aW1hZ2UvcG5n:ARYpf5...`) in the same doc — treat the 60-character row as stale/format-specific, not a hard limit on the full handle.

**LOCATION header** — `{"type": "header", "format": "location"}` (UTILITY or MARKETING only; no real-time locations). Send-time supplies `location: {latitude, longitude, name, address}`.

### Body (`BODY`, required, one per template)

- *"Body text string. Supports multiple parameters. Maximum of 1024 characters."* ([Template components](https://developers.facebook.com/documentation/business-messaging/whatsapp/templates/components)).
- Positional: `example: {"body_text": [["Pablo", "860198-230332"]]}`. Named: `example: {"body_text_named_params": [{"param_name": "first_name", "example": "Pablo"}]}`.
- `parameter_format` defaults to `positional`; `named` placeholders must be unique lowercase+underscore strings in `{{...}}` ([Template fundamentals](https://developers.facebook.com/documentation/business-messaging/whatsapp/templates/overview#parameter-formats)).

### Footer (`FOOTER`, optional, one per template)

- *"Footers are optional text-only components that appear immediately after the body component. Templates are limited to one footer component. Footers do not support variables."* *"60 characters maximum."* ([Template components](https://developers.facebook.com/documentation/business-messaging/whatsapp/templates/components#footer); also [Utility templates](https://developers.facebook.com/documentation/business-messaging/whatsapp/templates/utility-templates/utility-templates): *"Template footer text. Variables are not supported. Maximum 60 characters."*)

### Buttons (for completeness)

Up to 10 total buttons in a single `BUTTONS` component (`buttons` array); max 2 URL buttons, 10 quick replies, 1 phone-number button, 1 copy-code button; button label max 40 characters; URL max 2000 characters with 1 variable appended at the end and percent-encoding required at send time ([Template components](https://developers.facebook.com/documentation/business-messaging/whatsapp/templates/components#buttons)).

### Creation/review validation that affects the editor

From [Template review](https://developers.facebook.com/documentation/business-messaging/whatsapp/templates/template-review) and [Template management](https://developers.facebook.com/documentation/business-messaging/whatsapp/templates/template-management):

- Template names: `^[a-z0-9_]+$`, max 512 chars, unique per language within the Messaging account; violation returns error `100` (duplicate name returns `100` / subcode `2388024`, *"Content in This Language Already Exists"*).
- Parameter formatting rejection reasons: missing/mismatched curly braces, *"Variable parameters contain special characters such as a `#`, `$`, or `%`"*, non-sequential parameters, too many variables relative to message length, and *"The message template cannot start or end with a parameter (dangling parameters are not allowed)."*
- *"The number of emojis allowed in the body component may also be limited."*
- Duplicate detection: same wording in body and footer as an existing template is rejected (except `AUTHENTICATION`).
- Approval takes up to 24 hours; status communicated via `message_template_status_update` webhook and queryable via `GET /{TEMPLATE_ID}?fields=status`. Error `132018` for template component parameter issues at send time starting v23.0.

---

## 2. Meta Resumable Upload API (`header_handle`)

Source: [Upload a file (Graph API guides)](https://developers.facebook.com/docs/graph-api/guides/upload/); also [Template media](https://developers.facebook.com/documentation/business-messaging/whatsapp/templates/template-media) and [Media](https://developers.facebook.com/documentation/business-messaging/whatsapp/business-phone-numbers/media).

- **Step 1 — start session:** `POST https://graph.facebook.com/v27.0/<APP_ID>/uploads` with query params `file_name`, `file_length` (bytes), `file_type`, and `access_token=<USER_ACCESS_TOKEN>`. Required prerequisite: *"A Meta app ID"*, *"A file in one of the following formats: pdf, jpeg, jpg, png, mp4"*, *"A User access token"*. Valid MIME `file_type` values: `application/pdf`, `image/jpeg`, `image/jpg`, `image/png`, `video/mp4`. Response: `{"id": "upload:<UPLOAD_SESSION_ID>"}`.
- **Step 2 — upload bytes:** `POST https://graph.facebook.com/v27.0/upload:<UPLOAD_SESSION_ID>` with `--header "Authorization: OAuth <USER_ACCESS_TOKEN>"`, `--header "file_offset: 0"`, `--data-binary @<FILE_NAME>`. Response: `{"h": "<UPLOADED_FILE_HANDLE>"}` (sample: `{"h": "2:c2FtcGxl..."}`). Template docs show handles prefixed `4::` (e.g. `4::aW1hZ2UvcG5n:...`), which are the handles accepted in `example.header_handle`.
- **Resume:** `GET /upload:<UPLOAD_SESSION_ID>` with `Authorization: OAuth <USER_ACCESS_TOKEN>` returns `{"id": "upload:<...>", "file_offset": "<FILE_OFFSET>"}`; resume with `POST` and that `file_offset`.
- **Supported WhatsApp media / size limits** ([Media](https://developers.facebook.com/documentation/business-messaging/whatsapp/business-phone-numbers/media#supported-media-types)): JPEG/PNG 5 MB (8-bit RGB/RGBA), static WebP 5 MB (transcoded to JPEG; animated WebP and >4096 px edges rejected), documents (PDF, txt, Office) 100 MB, video (MP4/3GPP, H.264 + AAC) 16 MB; GIFs for Marketing Messages API are mp4 with max 3.5 MB ([Template components](https://developers.facebook.com/documentation/business-messaging/whatsapp/templates/components#media-header)). Mismatched MIME is error `131053`.

**Critical distinction:** The separate WhatsApp **Media Upload API** (`POST /{PHONE_NUMBER_ID}/media` → `{"id": "<MEDIA_ID>"}`, expires after 30 days) is used for **send-time** media headers (`"image": {"id": "<MEDIA_ID>"}` or `{"link": "<public URL>"}`), **not** for `example.header_handle` at template creation. Meta community support confirms passing a numeric `MEDIA_ID` as `header_handle` fails with error `131009` / subcode `2494102`; the two APIs are not interchangeable ([Meta developer community thread](https://developers.facebook.com/community/threads/782926421091919)). Also note the Resumable Upload API requires a **User access token** (not a system-user token), an operational constraint for server-side automation. A reported (unofficial-issue) edge case: `h` occasionally contains multiple newline-joined handles for PDFs; only a single handle belongs in `header_handle` ([community thread](https://developers.facebook.com/community/threads/1618129149239660)).

---

## 3. Meta send-time `header` parameters

Sources: [Template media](https://developers.facebook.com/documentation/business-messaging/whatsapp/templates/template-media#send-media-based-message-template), [Utility templates](https://developers.facebook.com/documentation/business-messaging/whatsapp/templates/utility-templates/utility-templates#send-a-utility-template), [Custom marketing templates](https://developers.facebook.com/documentation/business-messaging/whatsapp/templates/marketing-templates/custom-marketing-templates), [Template components](https://developers.facebook.com/documentation/business-messaging/whatsapp/templates/components#text-header), [MPM Templates](https://developers.facebook.com/docs/whatsapp/cloud-api/guides/send-message-templates/mpm-template-messages).

Endpoint: `POST https://graph.facebook.com/<API_VERSION>/<WHATSAPP_BUSINESS_PHONE_NUMBER_ID>/messages`, `type: "template"`, `template: {name, language: {code}, components: [...]}`.

- **Media header** (`image` / `video` / `document`): `{"type": "header", "parameters": [{"type": "image", "image": {"id": "<MEDIA_HEADER_ASSET_ID>"}}]}` (or `"link": "https://URL"`; `document` also supports `filename`). *"When defining your media object, you can either upload your media asset to our servers and use its media ID (using the `id` property), or host the asset on your server and use its URL (using the `link` property). If you're using link, your asset must be on a publicly accessible server or the message will fail to send."* Meta *"recommends that you upload your media assets and use their IDs when sending messages."*
- **Text header (1 variable):** positional `{"type": "header", "parameters": [{"type": "text", "text": "<HEADER_TEXT>"}]}` (Meta MPM Cloud API guide); named parameters add `"parameter_name": "<NAME>"`, e.g. `{"type": "header", "parameters": [{"type": "text", "parameter_name": "order_type", "text": "Order"}]}` (Meta Messenger Platform utility-messages doc; the Cloud API uses the same `parameter_name` convention for named parameters).
- **Location header:** `{"type": "header", "parameters": [{"type": "location", "location": {...}}]}`.
- **Footer:** no parameters component — it is static.
- **Success response:** `{"messaging_product": "whatsapp", "contacts": [{"input": "...", "wa_id": "..."}], "messages": [{"id": "wamid....", "message_status": "accepted"}]}`.
- **Text/markdown note:** For interactive service messages (not templates), Meta's [Message API reference](https://developers.facebook.com/documentation/business-messaging/whatsapp/reference/whatsapp-business-phone-number/message-api#headerobject) states text header is *"Emojis supported, no markdown"*, while body/footer are *"Emojis and markdown are supported"*. For templates, text headers explicitly forbid Markdown special characters.

---

## 4. Meta `POST /{TEMPLATE-ID}` — edit approved/rejected templates

Sources: [Template management — Edit templates](https://developers.facebook.com/documentation/business-messaging/whatsapp/templates/template-management#edit-templates), [Message Template API — POST /{Version}/{TEMPLATE_ID}](https://developers.facebook.com/documentation/business-messaging/whatsapp/reference/whatsapp-business-account/message-template-api#post-version-template-id), [Template fundamentals — Template review](https://developers.facebook.com/documentation/business-messaging/whatsapp/templates/overview#template-review).

- *"Only templates with an `APPROVED`, `REJECTED`, or `PAUSED` status can be edited."* (The API reference summary says *"Only approved or rejected templates can be edited"*; the management guide is more precise and includes `PAUSED`.)
- *"You can only edit a template's category, components, or time-to-live."* Request body properties include `components`, `category`, `parameter_format`, `allow_category_change`, `cta_url_link_tracking_opted_out`, `message_send_ttl_seconds`, `sub_category`, `display_format`, `is_primary_device_delivery_only`; response is `{"success": true}`.
- **Full replacement, not patch:** *"You cannot edit individual template components; the API replaces all components with the components in the edit request payload. Include every component you want to keep, even ones you are not changing. Any component you leave out is removed."* To remove an optional header, omit `HEADER` from `components`.
- *"You cannot edit the category of an approved template."*
- **Rate limit:** *"Approved templates can be edited up to 10 times in a 30-day window, or 1 time in a 24-hour window. Rejected or paused templates can be edited an unlimited number of times."*
- **Re-review:** *"After you edit an approved or paused template, the API automatically re-approves the template unless it fails template review."* Creation/edit both trigger automatic review ([Template fundamentals](https://developers.facebook.com/documentation/business-messaging/whatsapp/templates/overview)); rejected templates can be edited and resubmitted, or appealed with a sample ([Template review](https://developers.facebook.com/documentation/business-messaging/whatsapp/templates/template-review)). Status changes arrive via `message_template_status_update` webhook.

---

## 5. WhatsApp body text formatting syntax: two different syntaxes

**WhatsApp chat / template text (plain-symbol syntax)** — [WhatsApp Help Center, "How to format your messages"](https://faq.whatsapp.com/539178204879377/):

- Italic: `_text_` — *"place an underscore on both sides of the text"*
- Bold: `*text*` — *"place an asterisk on both sides of the text"*
- Strikethrough: `~text~` — *"place a tilde on both sides of the text"*
- Monospace: triple backticks; inline code: single backtick; bulleted list: `* text` or `- text`; numbered list: `1. text`; quote: `> text`. *"there's no option to disable this feature."*
- Meta's own template examples use this syntax in bodies: `"*You're all set!*\\n\\nYour reservation for {{number_of_guests}}..."` ([Utility templates](https://developers.facebook.com/documentation/business-messaging/whatsapp/templates/utility-templates/utility-templates)), and `"Just a quick reminder—your exclusive coupon code, {{1}}, *expires in only {{2}} days!*"` ([Template management](https://developers.facebook.com/documentation/business-messaging/whatsapp/templates/template-management)).
- **Constraints:** Text headers must not contain *"Markdown special characters"* ([Template components](https://developers.facebook.com/documentation/business-messaging/whatsapp/templates/components#text-header)). Body emojis are allowed but *"The number of emojis allowed in the body component may also be limited"* ([Template review](https://developers.facebook.com/documentation/business-messaging/whatsapp/templates/template-review)); variables cannot contain `#`, `$`, or `%`, cannot dangle at start/end, and cannot be adjacent or non-sequential.

**WhatsApp Flows markdown (different syntax — do not confuse)** — [Meta Flows Components](https://developers.facebook.com/documentation/business-messaging/whatsapp/flows/guides/components#richtext): Flow JSON 5.1+ `RichText` / `markdown: true` on `TextBody`/`TextCaption` uses `**bold**`, `*italic*`, `~~strikethrough~~`. This is the Flows UI surface, **not** Cloud API template body text.

**Twilio's formatting guidance conflicts with WhatsApp's** — [Twilio Content API FAQs](https://www.twilio.com/docs/content/faqs-and-troubleshooting#how-can-i-format-text): *"Use the following formatting options when inputting a string: `~strikethrough~`, `**bold**`, `*italics*`"*, and *"Are emojis supported? Yes."* This is markdown-style (`**bold**`, `*italics*`), unlike Meta's template `*bold*` / `_italic_`. See §12 for downstream impact.

---

## 6. Twilio Content API — base contract, media, cards, variables

**Base:** `https://content.twilio.com/v1/Content` (auth: `TWILIO_API_KEY:TWILIO_API_SECRET` or Account SID:Auth Token). Content SID is *"a 34-character string that starts with `HX`"* ([FAQs and Troubleshooting](https://www.twilio.com/docs/content/faqs-and-troubleshooting)). `POST /v1/Content` creates a template with `friendly_name`, `language`, `variables` (map of `"1": "sample_value"`), and `types` (object keyed by content type). Sample default values in `variables` are used for WhatsApp approval: *"If you plan to submit your content template for WhatsApp approval, use self-evident default variable values. These values are used as sample values during the approval process."* ([Quickstart](https://www.twilio.com/docs/content/create-and-send-your-first-content-api-template)). Variable rules: *"A single template can contain up to 100 variables. A variable key has a maximum length of 16 characters."* and *"Variables can be numeric or alphanumeric, but they can't contain spaces."* ([Using Variables with Content Templates](https://www.twilio.com/docs/content/using-variables-with-content-api)). A variable value can be up to 1,600 characters (recommend <250).

### `twilio/media`

Source: [twilio/media](https://www.twilio.com/docs/content/twilio-media).

- Data parameters:
  - `body` (string, *"Only required to get content template approved by WhatsApp"*, variable support: Yes): *"Maximum length: 1,600 characters. Each variable counts as one character at content creation time."*
  - `media` (string[], **Required**, variable support: Yes): *"The URL of the media you want to send. Variables are only supported after the domain. For example: `www.twilio.com/images/{{1}}`."*
- Notes: *"If you plan to submit this content template to WhatsApp for approval, a valid media sample is required. Static media urls should resolve to publicly hosted media files. Variable media urls should include a valid media URL suffix in the variable declaration. Only one type of media can be sent per approved variable WhatsApp media template."*
- *"If the content template's body starts or ends with a variable, it won't be approved by WhatsApp. The same applies if two variables are placed next to each other. A sample variable is required."*
- Media sample example: `"media": ["https://example.com/{{1}}"]`, `"variables": {"1": "images/library-logo-resource2x.width-1000.png"}` — *"The combined URL must contain the file type and must resolve to a publicly hosted file."*
- Metadata description: up to *"16 MB of media on WhatsApp"*. Twilio's [Guidance on WhatsApp Media Messages](https://www.twilio.com/docs/whatsapp/guidance-whatsapp-media-messages) says *"For a WhatsApp message, the maximum size limit is 20MB. The size limit for images is only 5 MB"*; supported images JPG/JPEG/PNG (WEBP only for stickers), documents PDF/DOC/DOCX/PPTX/XLSX, video MP4 (H.264 + AAC), audio OGG (opus)/AMR/3GP/AAC/MPEG, contacts vCard.

### `twilio/card`

Source: [twilio/card](https://www.twilio.com/docs/content/twiliocard).

- Data parameters:
  - `title` (string, No, variable support Yes): *"Title of the card. Maximum length: 200 characters for RCS; 1,024 characters for WhatsApp. Required if `body` is not specified."* For WhatsApp, *"include all text in `title` instead."*
  - `body` (string, No): *"RCS only. Body text of the card. Maximum length: 1,600 characters. Required if `title` is not specified."*
  - `subtitle` (string, No, **no variable support**): *"Subtitle of the card. Maximum length: 60 characters."* **"WhatsApp footers map to subtitles in `twilio/card`."**
  - `media` (string[], No, variable support Yes): *"Public URL of the media to send."* Variable media URLs must include a valid media URL suffix in the variable declaration (e.g. `"https://example.com/{{1}}"` + `"variables": {"1": "images/library-logo-resource2x.width-1000.png"}`).
  - `actions` (array, No, variable support Yes).
- WhatsApp rules: *"A template approved with one media type (Image, Video, or Document) can send only that media type. For example, a template approved with an image header cannot later send a video."* *"If the body starts or ends with a variable, or contains adjacent variables, WhatsApp requires a sample variable."* *"Button titles are limited to 20 characters."* *"When you send a card in-session without prior approval, WhatsApp allows a maximum of three buttons."* *"If you send a Content resource that contains buttons with different action types, the request fails. WhatsApp requires every button in a template to use the same action type."* For unapproved in-session cards only `QUICK_REPLY`, `URL`, `VOICE_CALL` are supported (no `PHONE_NUMBER`).
- `URL` action: `type: "URL"`, `title` max 25 chars (variable support *"in RCS and for WhatsApp in session"*), `url` variable support *"at the end of the string for WhatsApp outside a 24-hour window and for RCS in session"*.

### `whatsapp/card`

Source: [whatsapp/card](https://www.twilio.com/docs/content/whatsappcard).

- Data parameters:
  - `body` (string, **Required**, variable support Yes): *"The body of the card. Maximum length: 1,024 characters"*
  - `footer` (string, No, **no variable support**): *"The footer of the card. Maximum length: 60 characters"*
  - `header_text` (string, No, variable support Yes): *"Bolded header text of the card. `header_text` can't be present if `media` is present. Maximum length: 60 characters"*
  - `media` (string[], No, **no variable support** listed on this field): *"The URL of the media to send with the message. `media` can't be present if `header_text` is present."*
  - `actions` (array, **Required**, variable support Yes).
- Info/WhatsApp notes: *"On WhatsApp, a card must be approved as a template before it can be sent. If you use variables with `whatsapp/card`, then additional approval steps are required."* *"If you create a `whatsapp/card` content template with media and variables, and plan to submit this template to WhatsApp for approval, you must provide a valid media sample. Static media URLs should resolve to publicly hosted media files. Variable media URLs should include a valid media URL suffix in the variable declaration."* *"Only one type of media can be sent per approved variable WhatsApp card template."*
- Example response shows `header_text: "This is a {{1}} card"` and `footer: "To unsubscribe, reply Stop"`.
- `actions` types: `QUICK_REPLY` (`title` max 25 chars, variables supported in session; `id` postback payload), `URL` (`type: "URL"`, `title` max 20 chars no variables, `url` variables supported at end of URL string), `PHONE` / `PHONE_NUMBER` (`title` max 20 chars, `phone` E.164, no variables), `VOICE_CALL`.

### WhatsApp variable rules (Twilio's restatement of Meta's rules)

From [Using Variables with Content Templates — WhatsApp variable rules](https://www.twilio.com/docs/content/using-variables-with-content-api#whatsapp-variable-rules) and [63040: Template Rejected](https://www.twilio.com/docs/api/errors/63040):

- *"Content variables in approved WhatsApp templates can't contain newlines."*
- *"Content variables need to be in sequential order. They can be is non-sequential order within a template, but variable definitions should not skip over integers."* (`{{1}} ... {{3}}` without `{{2}}` is not allowed.)
- *"Content variables shouldn't be right next to each other. Meta considers variables separated only by a space as next to each other. Additionally, there needs to be characters separated by a space between the variables."*
- *"Content variables shouldn't start or end a body string without a sample. Meta considers variables strings ending in a variable followed by punctuation as a variable at the end of a string. There will need to be extra text after the variable."*
- 63040 also lists: *"The template contains newlines, tabs, or more than four consecutive spaces"*, *"Template body cannot have the \n newline character"*, *"Template footer cannot have emojis or the \n newline character"*, and duplicates of an existing template. (Note: this last rule is stricter than Meta's own body examples, which include `\n\n` — worth validating against a live Twilio submission.)

---

## 7. Twilio `PUT /v1/Content/{ContentSid}` — edit restrictions after approval submission

Sources: [Content API Public Endpoints — Edit a content template](https://www.twilio.com/docs/content/content-api-resources#edit-a-content-template), [92010: Invalid Content update](https://www.twilio.com/docs/api/errors/92010), [92009: The template associated with this SID has already been submitted for approval](https://www.twilio.com/docs/api/errors/92009), [Manage your templates with the Content Template Builder](https://www.twilio.com/docs/content/manage-your-templates-with-the-content-template-builder).

- *"You can edit a content template if it hasn't been submitted for approval on WhatsApp. You don't need to create a new template as editing a content template doesn't change its content SID. Updates to a content template affect only future messages that use the template; previously sent messages remain unchanged."*
- *"You can't edit content that you've submitted for WhatsApp approval, nor can you change its language."* Error `92010` fires on `PUT` after submission for approval or on any `language` change: *"If you need a different language, create a new template by duplicating the existing one and edit the copy."*
- Rate limit: `PUT /v1/Content/{ContentSid}` = 20 RPS per account.
- **This is the mirror image of Meta:** Meta allows in-place edits of `APPROVED`/`REJECTED`/`PAUSED` templates (full component replacement + auto re-review); Twilio **forbids** editing any submitted/approved Content SID. A Twilio "edit" means creating/duplicating a new `HX` Content SID, submitting it for approval, and repointing the app to the new SID.

---

## 8. Twilio approval request lifecycle and re-submission

Sources: [Content API Public Endpoints](https://www.twilio.com/docs/content/content-api-resources#submit-templates-for-approval), [Content API Quickstart](https://www.twilio.com/docs/content/create-and-send-your-first-content-api-template#fetch-an-approval-status-optional), [Content Types Overview — WhatsApp approval statuses](https://www.twilio.com/docs/content/content-types-overview#whatsapp-approval-statuses), [Message template approvals and statuses](https://www.twilio.com/docs/whatsapp/tutorial/message-template-approvals-statuses), [Manage your templates](https://www.twilio.com/docs/content/manage-your-templates-with-the-content-template-builder#duplicate-templates).

- **Submit:** `POST https://content.twilio.com/v1/Content/{ContentSid}/ApprovalRequests/whatsapp` with body `{"name": "<lowercase_alphanumeric_underscore>", "category": "UTILITY"|"MARKETING"|"AUTHENTICATION"}` (100 RPS). Response: `{"category": "UTILITY", "status": "received", "rejection_reason": "", "name": "...", "content_type": "..."}`.
- **Fetch:** `GET https://content.twilio.com/v1/Content/{ContentSid}/ApprovalRequests` (200 RPS) or `GET /v1/ContentAndApprovals`. Statuses:
  - `Unsubmitted` — *"hasn't been submitted to Twilio or WhatsApp for any sort of approval"*
  - `Received` — *"received by Twilio. It's not yet in review by WhatsApp."*
  - `Pending` — *"under review by WhatsApp. Review can take up to 24 hours."* (The approvals tutorial says *"typically approves or rejects it within minutes... human review and can take up to 48 hours"*.)
  - `Approved` — *"can be used to notify customers."*
  - `Rejected` — *"rejected by WhatsApp during the review process"* (`rejection_reason` returned on the approval request).
  - `Paused` — *"paused by WhatsApp due to recurring negative feedback"*.
- **PATCH:** `PATCH /v1/Content/{ContentSid}/ApprovalRequests/whatsapp` (20 RPS) is **only** *"Update the bid amount of a template"* for `MARKETING` templates (`bid_amount` is the only field you can update; approved templates max 100 updates/hour). It is **not** an edit/resubmit endpoint.
- **Re-submission options:** Error `92009` states *"Twilio expects you to create a new template copy before making changes"*: *"Duplicate the template, make your changes in the new copy, and submit the duplicate for approval. Create a new template with a new `HX` SID before resubmitting for approval."* The approvals tutorial likewise says *"Submit a new template with a different name and delete the rejected one. WhatsApp prevents reuse of the same template name for 30 days."* Alerts for status changes are available as Twilio Alarms on error codes 63041 (paused), 63042 (disabled), 63040 (rejected), 63046 (approved beta).
- Note: `allow_category_change` on approval submission was unpublished/deprecated by Twilio in 2025 ([changelog](https://www.twilio.com/en-us/changelog/whatsapp-reclassifications)) — *"API calls with this field will still submit the template for approval but will no longer prevent recategorizations."*

---

## 9. Twilio send-time parameters (media/header/body)

Sources: [Send templates created with the Content Template Builder](https://www.twilio.com/docs/content/send-templates-created-with-the-content-template-builder#content-fields-used-to-send-messages), [Messages resource](https://www.twilio.com/docs/messaging/api/message-resource), [Send WhatsApp notification messages with templates](https://www.twilio.com/docs/whatsapp/tutorial/send-whatsapp-notification-messages-templates#send-whatsapp-messages-with-approved-templates), [63030](https://www.twilio.com/docs/api/errors/63030), [35127](https://www.twilio.com/docs/api/errors/35127), [92005](https://www.twilio.com/docs/api/errors/92005).

- Send via the standard Messages endpoint with `ContentSid` (the `HX` SID) and optional `ContentVariables` — *"JSON string that defines values for placeholder variables in the template. Key-value pairs of placeholder variable names and substitution values. You can include up to 100 key-value pairs per request."* Example: `ContentVariables={"1": "Joe", "2": "O12235234"}`.
- **Do not send `Body` or `MediaUrl` with `ContentSid`:** *"Content template messages should be sent with `ContentSid` and optional `ContentVariables` instead."* Error `63030` and `35127` reject `Body` + `ContentVariables`; `92005`/`21654` reject `ContentVariables` without `ContentSid`.
- **Media/header at send time is a variable substitution**, not a separate `MediaUrl`: e.g. template `"media": ["https://example.com/{{1}}"]` with `"variables": {"1": "images/library-logo-resource2x.width-1000.png"}` is sent with `ContentVariables={"1": "images/..."}`; the resulting URL must be publicly reachable and include the file extension. Approved variable WhatsApp media templates can send **only the media type approved** (error `63030`, `63005`).
- Multiple channels/SDKs: Twilio's newer `POST https://comms.twilio.com/v1/Messages` Content API uses `"content": {"contentId": "HX..."}` and per-recipient `"variables": {"1": "...", "2": "..."}` keyed by positional index ([Send WhatsApp messages with Content Templates](https://www.twilio.com/docs/bulk-messaging/send-whatsapp-messages-with-content-templates)).

---

## 10. Cross-provider contract summary

| Concern | Meta Cloud API | Twilio Content API |
|---|---|---|
| Create | `POST /{V}/{WABA-ID}/message_templates` | `POST /v1/Content` |
| Text header | `HEADER` + `format: TEXT`, 60 chars, 1 var, no Markdown, `example.header_text` / `header_text_named_params` | `whatsapp/card.header_text` 60 chars (variables yes) **and** `media` mutually exclusive; `twilio/card.title` (1,024 chars on WhatsApp) + `subtitle` (60 chars, no vars) = footer |
| Footer | `FOOTER`, 60 chars, **no variables** | `whatsapp/card.footer` 60 chars, **no variables**, no emojis/`\n` per 63040; `twilio/card.subtitle` 60 chars, **no variables** |
| Body | `BODY`, 1,024 chars, variables + `example.body_text` / `body_text_named_params` | `whatsapp/card.body` 1,024 chars; `twilio/media.body` 1,600 chars; `twilio/card.title` 1,024 chars for WhatsApp |
| Media sample | Resumable Upload API `h` handle → `example.header_handle: [handle]` (User access token; `pdf/jpeg/jpg/png/mp4`, MIME `application/pdf`, `image/jpeg`, `image/jpg`, `image/png`, `video/mp4`) | Public HTTPS media URL in `media`, or URL suffix in `variables` (e.g. `"images/file.png"`), default values double as approval samples |
| Edit approved | `POST /{V}/{TEMPLATE_ID}`, `APPROVED`/`REJECTED`/`PAUSED`, full `components` replacement, ≤10/30d and ≤1/24h for approved, auto re-approval unless review fails | **`PUT /v1/Content/{sid}` forbidden once submitted for approval** (92010, 92009); duplicate to a new `HX` SID and resubmit; language immutable |
| Approval status | `PENDING` / `APPROVED` / `REJECTED` / `PAUSED` + `message_template_status_update` webhook | `Unsubmitted` / `Received` / `Pending` / `Approved` / `Rejected` / `Paused`; `GET /v1/Content/{sid}/ApprovalRequests`, Alarms 63040/63041/63042/63046 |
| Send-time | `POST /{PHONE_NUMBER_ID}/messages`, `template.components[{type: "header", parameters: [...]}]` (`text`, `image`/`video`/`document` with `id` or `link`, `location`) | `ContentSid` + `ContentVariables` JSON map (`"1": ...`); no `Body`/`MediaUrl`; media supplied via URL variable |
| Formatting | `*bold*`, `_italic_`, `~strikethrough~` (WhatsApp Help Center); no Markdown in text header | `**bold**`, `*italics*`, `~strikethrough~` per Twilio FAQ (markdown-style) |

---

## 11. Surprises that reshape downstream tickets (#475–#481)

1. **Twilio cannot edit an approved/submitted template in place (92010/92009).** Any "edit approved template" feature for Twilio must duplicate/create a new `HX` Content SID, submit for approval, and migrate references — completely different from Meta's `POST /{TEMPLATE-ID}` (which replaces all components and auto re-approves with a 10/30-day and 1/24-hour cap). Do not design one shared "edit" abstraction with identical semantics.
2. **Meta `header_handle` ≠ Twilio media URL ≠ Meta send-time media ID.** Creating a Meta media-header template requires the Resumable Upload API with a **User access token** and an `h` handle in `example.header_handle`; sending that template later uses `/{PHONE_NUMBER_ID}/media` `id` or a public `link`. Twilio requires a public HTTPS URL (or URL suffix variable) at creation and at send time. Storing "a media URL" alone is insufficient for Meta creation; storing a `handle` alone is insufficient for Meta sending.
3. **Two different formatting syntaxes, plus a provider contradiction.** WhatsApp Help Center defines `*bold*` / `_italic_` / `~strikethrough~`; Twilio's Content FAQ says `**bold**` / `*italics*` / `~strikethrough~`; Meta's Flows docs use a third markdown syntax for Flows only. A formatter shared across Meta and Twilio will render incorrectly for at least one provider unless provider-specific escaping/formatting is applied. Text headers forbid Markdown special characters on Meta, and Twilio error 63040 forbids emojis/newlines in footers.
4. **Meta edit = full component replacement.** An edit payload omitting `HEADER` or `FOOTER` deletes it; callers must hydrate and resend all existing components. Category cannot be changed on an approved Meta template.
5. **Twilio has three card-like types with non-interchangeable field names and limits** (`twilio/media` `body`/`media`, `twilio/card` `title`/`subtitle`/`media`, `whatsapp/card` `body`/`footer`/`header_text`/`media` with `header_text` and `media` mutually exclusive and `media` having no variable support on that type). A single "header/footer/media" UI must map per type; "footer" is `FOOTER` on Meta, `footer` on `whatsapp/card`, and `subtitle` on `twilio/card`.
6. **Variable placement/sample rules are strict on both sides and differ.** Meta forbids `#`/`$`/`%` in variable parameters, dangling variables at body start/end, and caps emoji count; Twilio requires sequential indices, no adjacent variables (even separated by a single space), no newlines in variables, and self-evident defaults as approval samples. Media URL variables can only be a path suffix after the domain. Only one media type per approved variable WhatsApp media/card template.
7. **Twilio `PATCH /ApprovalRequests/whatsapp` is bid-amount only**, not a resubmit mechanism; `allow_category_change` no longer functions. Rejected Twilio templates require a new name + new `HX` SID (name blocked for 30 days).
8. **Template name rules:** Meta `^[a-z0-9_]+$`, max 512, unique per language (duplicate returns `100` / subcode `2388024`); Twilio approval `name` also lowercase alphanumeric + underscores, and duplicate body/footer with a different name is rejected.
