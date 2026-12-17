---
name: iys-hunt
description: Bug hunt of İYS and message consent (2026-12-17): a stop word from a checkout phone, an SMS refusal pushed for both numbers; what read clean, what was left
module: sms
---

## What was fixed?
- A stop word (SMS inbox, WhatsApp) found its contacts by `contacts.mobile_phone` alone. A stop sent from the billing phone of a checkout contact's latest order wrote no refusal, and `pg_sms_marketing_permission()` kept sending to that phone. `pg_sms_stop_refusal()` now reads `pg_sms_marketing_contacts()`, the same contacts the permission check reads (mobile number, or checkout answer with that billing phone).
- An SMS refusal was pushed to İYS for one number, the contact's mobile. A contact whose checkout yes had gone to İYS for the billing phone kept that ONAY in İYS after saying no, while the refusal stops both numbers here.
- `pg_iys_push_numbers()`: a yes goes with the number it was asked about (`pg_iys_push_number()`); a refusal goes with the mobile and, when the contact answered at a checkout, the latest order's billing phone, one call per İYS recipient. A stop on the second call keeps the cursor before the row.

## What read clean?
- `pg_iys_answer()` outcomes (4xx row passed over; 401/403/404/408/429, 5xx, 3xx, no answer stop with the cursor kept), token cached per run, push before pull, dry run calls nothing and keeps the cursor.
- Two answers in a row: pushed in `consent_log.id` order; a pulled change older than the contact's own latest answer is passed over (`pg_iys_change_outdated()`); a page with ONAY then RET ends in its last state; an ONAY never sets `opt_in`.
- No address or number: the row is counted as skipped and the cursor moves on. Brand missing: `pg_iys_app_complete()` is false and the run does nothing.
- Switched off: `pg_iys_email_refused()` answers false, so e-mail campaigns read the local `opt_in` only; the cursors stay; a save for another code, environment or brand resets them (`iys-settings-card.md`).
- Senders: `email_campaign_job_prepare()`, `send_email_campaign.php`, a flow's marketing mail and the feedback send read `pg_iys_email_refused()`; marketing SMS and WhatsApp read `pg_sms_marketing_permission()`.
- One-click unsubscribe, preferences, checkout and the stop word write `consent_log` rows that the push sends.

## What was left?
- `iys_email_status` and `iys_sms_status` belong to the address or number, but stay on the contact when a person or staff changes the contact's e-mail address or mobile number (about 25 writers of `contacts`): a refusal held for the old address keeps commercial mail from the new one until İYS answers again. Not fixed here: every writer would need it.
- A push answer sets `iys_sms_status` on the answering contact only; other contacts with the number get it only if İYS's changes list carries the brand's own pushes, which is not verified.
- No İYS account was reached and no database was used: the fixes are covered by unit tests and source checks only.

Related: docs/memory/platform/iys-client.md, docs/memory/platform/iys-sms-channel.md, docs/memory/core/sms-consent-box.md
