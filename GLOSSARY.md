# Gym Management

The domain of gym memberships, attendance and biometric access terminals.

## Language

**ADMS command ledger**:
The record of commands issued to biometric attendance terminals and the outcome of each delivery attempt.
_Avoid_: command queue, command pipeline

**Punch event**:
A raw verification signal received from a biometric terminal, before the system decides whether it grants access.
_Avoid_: scan, ATTLOG, biometric log

**Attendance check-in**:
The attendance record opened when a verified punch event grants access to a gym member, trainer, or staff member. For a member or trainer, a second verified punch closes the open check-in instead of opening another; for a staff member it closes the open attendance session, and a later punch opens a new session.
_Avoid_: punch-in, attendance log

**Normal punch**:
An ADMS `ATTLOG` status of `255`, meaning an ordinary verification carrying no in/out direction; it is interpreted as a check-in at the point where punch events become attendance records.
_Avoid_: status 255, check-in status

**Attendance session**:
The interval between a staff member's check-in and the check-out that closes it; a staff member may have several sessions in one day, and each session counts as one unit of worked time.
_Avoid_: visit, punch pair, shift log

**Break punch**:
An ADMS `ATTLOG` status of `2`–`5` from a staff member's terminal, recorded against the attendance session as a break and excluded from worked hours.
_Avoid_: rest status, out-punch

**Staff member**:
A person engaged by a gym in the role of manager, receptionist, or trainer. A person holding more than one of these roles at the same gym is still one staff member with one attendance history. Owners and administrators are not staff members.
_Avoid_: employee, personnel

**Active gym user**:
A user with an active link to a gym, eligible for that gym's notifications.
_Avoid_: member, tenant user, gym member

**Worked hours**:
The sum of a staff member's completed attendance sessions on a day. An open session contributes tentatively until it is closed, and break punches do not add to worked hours.
_Avoid_: hours logged, time clock

**Present day**:
A calendar date on which a staff member's worked hours reach the minimum set by the gym. A session that spans midnight belongs to the date of the check-in that opened it.
_Avoid_: attended day, attendance day

**Terminal admin privilege**:
The elevated privilege granted to a staff member's biometric credential on a terminal, enabling administrative functions at the terminal; distinct from the app roles of manager, receptionist, and trainer.
_Avoid_: device admin role, super user

**Provider message id**:
The identifier a WhatsApp provider assigns to an accepted message, used to match later delivery reports to that send. It is a Meta message id or a Twilio message SID, depending on the provider.
_Avoid_: Twilio SID, message SID, external id

**WhatsApp account**:
A gym's WhatsApp sending identity and the account state the gym manages: its provider, verification and account standing. Meta's external equivalent is a WABA.
_Avoid_: messaging account, provider account

**WABA**:
Meta's WhatsApp Business Account, the external account that owns a business's phone numbers and message templates.
_Avoid_: WhatsApp account, business account, messaging account

**WABA verification**:
Meta's verdict on the business behind a WABA. It is separate from the review verdict that decides whether the account may operate.
_Avoid_: verification, verified status, business verification

**Account review verdict**:
Meta's decision whether a WABA may operate. An approved account can still be business-unverified.
_Avoid_: verification, approval, account status

**Quality rating**:
Meta's assessment of a phone number's messaging quality, which governs how much that number may send.
_Avoid_: quality score, rating update

**Provider messaging limit**:
Meta's rolling 24-hour budget of unique recipients a WABA may message. It is a recipient budget, not a count of broadcasts.
_Avoid_: broadcast daily limit, messaging cap, messaging quota

**Local broadcast allowance**:
The number of broadcasts a gym may send today under its own daily gate, distinct from the provider messaging limit.
_Avoid_: broadcast daily limit, messaging limit

**Welcome credits**:
The 50 credits granted at setup to a gym whose WhatsApp sends are billed by Fluxfitness. A gym that bills Meta directly receives none.
_Avoid_: free credits, signup credits

**WhatsApp usage log**:
The gym-scoped record of each WhatsApp send attempt, whether the provider accepted or rejected it.
_Avoid_: message log, send history, billing log

**Audience filter**:
A rule over member attributes (membership plan, trainer, membership validity, payment status) that determines which gym members become broadcast recipients.
_Avoid_: member filter, segmentation rule, filtering criteria

**Recipient**:
A gym member chosen to receive a WhatsApp broadcast, either by an audience filter or by individual selection. A recipient removed from the audience stays excluded until the audience is reset or its filters change.
_Avoid_: target member, selected member, filtered member

**Audience mode**:
The choice between an audience filter and a hand picked set of members for a broadcast. Switching modes clears the other mode's recipients, filters and exclusions.
_Avoid_: recipient mode, target mode, selection type

**Broadcast series**:
A standing instruction to repeat a WhatsApp broadcast on a defined cadence — a frequency, its clock times and an optional end — until it is paused, cancelled or completed. Each occurrence produces a broadcast of its own.
_Avoid_: recurring schedule, broadcast template, cron job

**Broadcast run**:
A single actual send of a broadcast, started on its own or produced by a broadcast series. Each run has its own recipients and outcome.
_Avoid_: occurrence, iteration, send batch

**Delivery status**:
The provider-reported state of an accepted WhatsApp message: sent, delivered, read, failed or undelivered. It moves forward only, a read receipt implies delivery, and failure ends the sequence.
_Avoid_: message state, callback status, receipt

**Default template**:
A system-provided WhatsApp message blueprint available to every gym as a starting point; gyms never send it directly and cannot edit it.
_Avoid_: master template, system template, blueprint

**Gym template**:
A WhatsApp message template owned by a gym, created from scratch or from a default template, and submitted for Meta approval; it is the only kind used in broadcasts and automated notifications.
_Avoid_: custom template, copy, imported template

**Header modality**:
The single format a template's optional header takes: none, text, image, or document. Text and media headers are alternatives, never combined.
_Avoid_: header type, header format

**Media header**:
A template header that carries an uploaded image or document instead of text.
_Avoid_: attachment, template media, media file

**Template footer**:
Optional static text shown below a template body; it never contains variables.
_Avoid_: subtitle, footer text

**Provider media asset**:
An uploaded media file together with the provider-specific identifiers required to submit and send a template that uses it.
_Avoid_: media URL, media handle

**Re-approval**:
The provider review triggered by changing the content of an already approved template; until it completes, the template is pending and cannot be used to send messages.
_Avoid_: template edit, resubmission

**Variable map**:
The mapping of positional `{{n}}` tokens within one template component to their labels, sample values, and data sources. Header and body each have an independent map.
_Avoid_: placeholder map, variable_placeholder
