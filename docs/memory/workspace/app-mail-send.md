---
name: app-mail-send
description: An application key that sends Workspace e-mail by itself: the stored permission, pg_app_mail_send_verdict(), the gate's answers, the daily count, sent_app_id
module: app_mail_send
---

## What decides whether a key sends?
- `api_apps.mail_send_boxes` (ws_mail_boxes ids, comma separated; empty: not allowed) and `api_apps.mail_send_daily` (mails a day; 0 lets none through). Schema step `upgrade_2026_11_0_app_mail_send()`, 11.0.295. Written only by Application Access's "Send e-mail without approval" row (`api/app-mail-send-screen.md`).
- `pg_app_mail_send_verdict($app, $box_id, $sent_today)` (`includes/fn/app_mail_send.php`, pure): `not_allowed` (no list, box 0 or not listed; asked before the limit), `daily` (`$sent_today >= mail_send_daily`), else `allowed`. `pg_app_mail_send_boxes()` reads the list.
- Owner (2026-12-01): a key allowed to may send to any address, new mails and answers; "answers only" would not stop a leak and would read as safe (`workflow/decisions-made-product-130.md`). Built in #12725 (gate), #12790 (screen), #12845 (what is seen).

## What does the gate do?
- `ws_api_mail_send_gate($box_id)` (`includes/workspace/api_mail.php`): a device session or an OAuth connection (`api_current_device()` set) passes as before. A key: 403 `forbidden` for a WhatsApp or SMS box (the old person-only words); otherwise it reads the two columns and asks the verdict.
- Before 11.0.295 has added the columns (`ws_api_mail_app_send_ready()`: both `api_apps` columns and `ws_mail_items.sent_app_id`, which may follow in a later pass) a key is not allowed. A failed query ends the request, so nothing reads them before: `GET /auth/me`, the sent mark, Application Access's count, Sends and the removal of a mailbox ask too (`workflow/bug-hunt-areas-app-mail-send.md`).
- A dry run at the limit gets the same 429 but tells nobody: the bell line is written only outside a dry run.
- Refusals: 403 `forbidden` "This application is not allowed to send e-mail from this mailbox by itself; keep a draft, or ask an administrator to allow it in Application Access."; 429 `rate_limited` "This application has reached its daily limit of {var:1} e-mails set in Application Access; keep a draft, or send again tomorrow."
- It runs once the mailbox is known: reply after the conversation is read (its `box_id`), new mail with the body's `box_id`, a draft after the draft is read. So a key not allowed gets 404 for an unknown conversation or draft before the 403.
- The person's checks still follow: `workspace:mail_send` scope, `ws_mail_send_check()` / `ws_mail_reply_check()` (box and channel rights, hourly limit, bounce list, `unknown_domain`).

## What stays closed to a key?
- No switch lets an application do everything without approval: an ability closed to keys is opened one by one, as a named permission under "Advanced" in Application Access (`decisions-made-product-130.md`).
- Routes marked `moves_money`, user and account management, `ws_api_person_only()` answers (read marks, joining, clearing a channel). Pinegrap AI and model assistants hold no key and keep drafts; an agent's channel tier (`agent-risk-tiers.md`) does not open sending.

## How is the day counted?
- `ws_api_mail_app_sent_today()`: out items with `sent_app_id` = the key's application and `created_at >= strtotime('today')` (the site's time zone), failed ones included. No index on `sent_app_id`: a key's send scans the table; only keys allowed to send reach it.
- `ws_api_mail_mark_sent_app()` sets `sent_app_id` after `ws_mail_send()` (new mail, draft, an answer with HTML or files) and after `ws_mail_reply_send()`. A device session or OAuth connection leaves 0. A direct answer whose SMTP send failed writes no item, so it is not counted; a queued mail that later fails is.
- Two parallel calls may both pass the count; the limit is a guard, not a lock.

## Tests?
- `tests/app_mail_send_test.php`; the gate's place in `workspace_api_mail_test.php` and `workspace_mail_drafts_test.php`. Not run on a database or a mail server.

## What do people and agents see?
- "Sent by", the daily-limit bell line, `mail_send` in `GET /auth/me`: `app-mail-send-seen.md`.
