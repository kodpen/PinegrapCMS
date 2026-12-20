---
name: mail-phone-reply
description: Reply by WhatsApp from a Workspace conversation (WA14a #9405, WA14b #9446): text or a file inside the 24 hours, a template after them, the queue row, its outcome, Send again, the drawer
module: whatsapp_reply
---

## When can a WhatsApp conversation be answered?
- Text and a file only inside the 24 hours after the customer's last message (`PG_WHATSAPP_WINDOW`, from `ws_mail_conversations.last_in_at`): WhatsApp takes free messages only then. After them the card keeps "Reply by WhatsApp" beside "The 24 hours … have passed", and the drawer offers the approved templates.
- For whoever may answer in the conversation's channel (`ws_mail_can_answer()`), with WhatsApp set up (`pg_whatsapp_ready()`), on the WhatsApp box's conversations only (`ws_mail_phone_reply_target()`).

## What does Reply by WhatsApp do?
- The card's button (payload `whatsapp_reply`, `whatsapp_window` seconds left) opens a drawer: whom it goes to, the time left ("WhatsApp takes a written answer for 5 h 30 min more."), then by the window:
  - open: the answer (at most 4096 characters, plain), saved replies, File (one, `ws_mail_compose_files()` as New e-mail's), Send by WhatsApp.
  - closed: Template, its text, a field per variable (`mail-phone-reply-files.md`).
- One action `ws_whatsapp_reply` takes text, `files[]`, or `template` (`name|language`) with `values` (JSON, slot key => value).
- `ws_mail_phone_reply_send()`: a `ws_mail_items` row direction out (`to_list` the number, `send_state` queued, `user_id` the writer, `body_text` the text, the caption or the filled template's text), a message under the card with the words and the file (`ws_store_file_bytes()`, the channel's folder), the conversation set waiting (`first_reply_at` once), then `ws_mail_phone_dispatch()`. Nothing is written when a check refuses.

## How does it leave?
- Text or file: `pg_whatsapp_enqueue_reply()` (`includes/fn/whatsapp_reply.php`): a `whatsapp_outbox` row kind `reply`, category `SERVICE`, no template, payload `{"type":"text","text":…}` or a file's (`mail-phone-reply-files.md`), reference `wsr:<item>:<previous row>`, `expires_at` the window's end (an unsent row expires then instead of reaching Meta, which refuses it: 131047). Refused on a demo site, before the upgrade, while WhatsApp is off.
- `pg_whatsapp_queue_run()`: text by `pg_whatsapp_cloud_send_text()` (`preview_url` false), a file by `pg_whatsapp_reply_send_media()` (`mail-phone-reply-files.md`), every other row as a template.
- After each send of a `reply` row, `pg_whatsapp_reply_outcome()` writes the outcome on the item by the e-mail answer's rules (`ws_mail_send_outcome_change()`): sent, or Not sent with the reason and `mail_unsent` to the writer. An uncertain send reads Not sent with the queue's reason; it is never sent again by itself.
- A `reply` row stuck in `sending` over 15 minutes (`PG_WHATSAPP_QUEUE_STUCK`) is made uncertain by the next sweep (`pg_whatsapp_queue_stuck_outcomes()`), which tells `pg_whatsapp_reply_outcome()`. Before #17062 (#17042) it stayed Waiting to be sent.

## Send again and the badge?
- `ws_mail_resend()` hands a WhatsApp item to `ws_mail_phone_resend()` (what it sends: `mail-phone-reply-files.md`). One press counts, the new row's reference names the previous row. A refusal says its own reason (error `phone`).
- A refused new attempt keeps the row before on the item (`pg_whatsapp_reply_outcome_row()`, `whatsapp-reply-hunt.md`).
- `ws_mail_send_badge_html()` reads "Sent by WhatsApp" for a phone item.

## Status and holder?
- A WhatsApp card has no `mail_reply`: the reply row is drawn when `whatsapp_reply` is set and the status buttons send `mail_reply || whatsapp_reply`.

## How was it verified?
- `tests/whatsapp_reply_test.php` (window, row, Meta's request, badge, wiring); the sweep: `tests/whatsapp_queue_test.php`. Sandbox (no Meta): the drawer and a queued answer.

Related: docs/memory/workspace/mail-phone-reply-files.md, docs/memory/workspace/mail-phone-conversations.md, docs/memory/platform/whatsapp-outbox-queue.md, docs/memory/workspace/mail-tables-sending.md
