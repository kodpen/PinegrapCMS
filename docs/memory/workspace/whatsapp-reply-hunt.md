---
name: whatsapp-reply-hunt
description: Bug hunt of Reply by WhatsApp from a Workspace conversation (2026-12-19): Send again after a refused enqueue, long template values, the window's minutes; read clean, issue #17042
module: whatsapp_reply
---

## Which area was read?
- `includes/fn/whatsapp_reply.php` whole, and the reply parts of `includes/workspace/mail_phone.php` (target, file, send, dispatch, Send again, drawer form), `api_mail.php`'s WhatsApp reply, the queue's reply branch in `whatsapp.php`, the drawer in `assets/js/workspace_mail.js`.

## What was fixed?
- A Send again the queue refused (WhatsApp off, consent withdrawn) left the item naming no queue row (`outbox_id` 0). The next Send again reused the first attempt's reference `wsr:<item>:0`, which the queue already held.
- So a text answer failed again ("The answer could not be sent"), a template answer took the old failed row as its own and stayed "Waiting to be sent", and inside the 24 hours a template's filled text went as free text.
- `pg_whatsapp_reply_outcome_row()` (pure): an outcome with no row keeps the row the item named.
- A template value longer than a header (60) or body (1000) value takes was cut short at the send while the drawer's preview showed it whole. `pg_whatsapp_reply_template_fill()` now refuses it: "{{1}} holds at most 60 characters."
- The time left read one minute too many on whole hours ("2 h 1 min" with two hours left). Only the last minute reads "1 min" now.

## What read clean?
- Window: from `last_in_at` (the customer's message, sent time), unix seconds on both sides, closed at exactly 24 h in both the check and the row's `expires_at`.
- Text 4096 and caption 1024 counted in characters (`mb_strlen`); the number taken from the conversation, never the request; rights by `ws_mail_can_answer()`.
- Files: Meta's kinds and sizes before the queue and again at the send; one file only.
- Templates: offered only when every variable can be typed; the card's text and the components built from the same values (`pg_whatsapp_message_value()`); consent asked before the write and at enqueue; a single-use offer key never resent.
- Reference parse anchored (`/D`), so an outcome never reaches another item; Send again counts one press (`send_state = 'failed'` condition). Drawer text by `textContent`, preview escaped.

## What was left?
- #17042: a row the queue's stuck-`sending` sweep turns uncertain never reaches `pg_whatsapp_reply_outcome()`, so the item stays "Waiting to be sent" and Send again refuses it (`whatsapp.php`, outside the area).
- The answer box's `maxLength` counts UTF-16 units, so text with emoji stops a little before the server's 4096 characters: it refuses nothing Meta would take.

Related: docs/memory/workspace/mail-phone-reply.md, docs/memory/workspace/mail-phone-reply-files.md
