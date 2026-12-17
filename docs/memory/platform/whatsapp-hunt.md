---
name: whatsapp-hunt
description: Bug hunt of WhatsApp (2026-12-17): a reinstated template, a stop word tapped as a button, untranslated not-queued log lines; what read clean, what was left
module: whatsapp
---

## What was fixed?
- A template Meta reinstated (webhook event REINSTATED, a pause lifted) was stored with status `REINSTATED`. Every sender asks for `APPROVED`, so order moments, forms, flows and the reply drawer skipped it until the six-hourly refresh. `pg_whatsapp_template_change()` now writes APPROVED.
- A stop word sent by tapping a quick-reply button (`button`) or choosing a reply button or list item (`interactive`) wrote no marketing refusal: `pg_whatsapp_inbox_stops()` read typed text only. It now reads all three; a reaction or a caption still does not count.
- "WhatsApp message … was not queued" (order moments, `whatsapp_messages.php`) and the form's line (`whatsapp_forms.php`) went to the activity log in English only; both are `lang()` now.

## What read clean?
- `whatsapp_webhook.php`: verify token by `hash_equals`, challenge echoed only as a short token, signature HMAC-SHA256 over the raw body, body capped at 3 MB before reading, rate limit and offence count, no session.
- Duplicates: inbound by `INSERT IGNORE` on the wamid (bell, channel, flow event and stop refusal once); delivery states only go forward; a queued message's reference is UNIQUE and an offer key is made only for a reference not queued yet.
- Queue: claim by status, stuck `sending` turns uncertain and is never resent, retry only on Meta's retryable codes and before expiry, marketing consent asked at enqueue and at the send (also when Meta moved the template to marketing or it carries a key), service events refuse a marketing template.
- 24 hours: a reply row expires at the window's end; Send again and the drawer read the window from `last_in_at`.
- Media: reply files checked by ending and size at queue and at send; received files by Meta's type, size and a byte cap.
- Panel: the bell escapes sender and text with `h()`; the customer history line is escaped by its renderer.

## What was left?
- A reply Meta accepted and later reported failed by webhook (status `failed`) stays "Sent" on the Workspace item: `ws_mail_send_outcome_change()` never moves a sent item back, a Workspace rule shared with e-mail.
- Meta's own marketing opt-out button ("Stop promotions") is no word of the stop list (`sms-incoming-stop-words.md`, owner #9286); Meta itself then refuses marketing to that number (131050).
- A shared offer code (no key) in a utility template is not re-gated as marketing at the send; Meta classes offer templates as marketing, so the template's category gates it.

Related: docs/memory/platform/whatsapp-overview.md, docs/memory/platform/whatsapp-webhook-events.md
