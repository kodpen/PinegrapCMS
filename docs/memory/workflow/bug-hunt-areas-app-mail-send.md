---
name: bug-hunt-areas-app-mail-send
description: The bug hunt of an application key's own e-mail send and the outgoing mail queue, 2026-12-02, #12896: four faults fixed, what read clean
---

## What was the area?
- An application key that sends Workspace e-mail by itself: `includes/fn/app_mail_send.php`, the send gate and its routes in `includes/workspace/api_mail.php` and `api_mail_drafts.php`, the daily count, the owner's bell line, `mail_send` in `GET /auth/me`, Application Access's row (`includes/api/app_mail_send_view.php`). Start files `workspace/app-mail-send.md`, `workspace/app-mail-send-seen.md`.
- The outgoing queue: `includes/fn/mail_queue.php` (retry ladder, permanent errors, stale `sending` rows, outcome hook, delete, Retry), where it calls `email()`, `mail_transport.php` and `mail_bounces.php`; Communication › Sends (`mail_queue_list.php`, `messages_sends.php`).
- Not read again: `includes/workspace/mail_send.php` and New e-mail (`bug-hunt-areas-workspace-mail-send.md`).

## What did it fix? (#12896)
- Communication › Sends stopped at "Query failed" on a page with a Workspace mail while the 2026.11.0 step had not yet added `ws_mail_items.sent_app_id`: `pg_mail_queue_sent_apps()` read it as if a failed query returned false. A failed query ends the request (`pg_db_run()`); it now asks `pg_schema_has()` first.
- For the same reason a key's send routes and its `GET /auth/me` answered "Query failed" instead of the key not being allowed, and removing a mailbox or opening Application Access between the step's passes stopped too. `ws_api_mail_app_send_ready()` and `pg_schema_has()` now guard every read.
- `GET /auth/me` named in `mail_send.box_ids` a listed mailbox the key's person may not send from (found on a sandbox by Application Access's hunt, #12906): allowed there, then 403. `ws_api_mail_send_reach()` now keeps the listed boxes among `ws_mail_send_boxes()` of that person.
- A dry run of a send at the daily limit wrote the owner's bell line "An application reached its daily e-mail limit". It still gets the 429; the line is told only outside a dry run.

## What read clean?
- Every API way a key gets a mail out goes through the gate with the mailbox it leaves from: reply (plain, HTML or files, WhatsApp closed), new mail, draft send (a reply draft's box is its conversation's, which never changes). The panel's Send again, Send later and Undo send are no API routes; flow publishing is the person's own.
- The day: the site's time zone (`init.php`), failed and bounced mails counted, two calls at once may pass (a guard, not a lock, as decided).
- The queue: permanent only for what the stored message decides (no recipient, empty body, a refused address, a gone connected account, an unreadable server password, a 4xx of a sending service but 401, 402, 403, 408, 429); a stale `sending` row counts the lost attempt once; the outcome hook after every final state; Delete tells `failed`; Retry resets the attempts.
- The API's `send_state` and the Sends row agree but for a Retry in flight (Sends reads queued, the item failed until the outcome comes).

Related: docs/memory/workflow/bug-hunt.md, docs/memory/workspace/app-mail-send.md, docs/memory/core/mail-queue-outcome.md
