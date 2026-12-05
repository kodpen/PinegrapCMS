---
name: bug-hunt-areas-app-key-mail-send
description: Third bug hunt of an application key sending e-mail under its own permission (2026-12-04, #13132): the row with the Workspace off and its Turkish label fixed, what read clean, the sandbox
---

## What was the area?
- The `[plan:app-key-mail-send]` PRs #12725, #12790, #12845, #12885: `includes/fn/app_mail_send.php`, the gate in `includes/workspace/api_mail.php` and `api_mail_drafts.php`, `includes/api/app_mail_send_view.php`, the saves in `api_settings.php`, `GET /auth/me`'s `mail_send`, the route and guide words. Start files `workspace/app-mail-send.md`, `api/app-mail-send-screen.md`.
- Read before by #12896 (`bug-hunt-areas-app-mail-send.md`) and #12906 (`bug-hunt-areas-app-key-mail.md`).

## What did it fix? (tests/app_key_mail_send_hunt_test.php)
- With the Workspace off, mail and its API routes stay on and a key holds "Send e-mail", but Application Access drew no "Send e-mail without approval" row: its mailbox list asked `WORKSPACE_ENABLED`. No key could be allowed there, and one allowed before the switch went off kept sending with no row to turn it off. The list asks `ws_mail_on()` now.
- The Turkish label "Onaysız e-posta gönderme" read as the order "do not send e-mail without approval", the opposite of the switch. Now "Onay beklemeden e-posta gönderimi".

## What read clean?
- Every API route that puts a mail out (reply, new mail, draft send) passes the gate with the box it leaves from; a reply draft keeps its conversation's box; no other route sends (forward and Send later are panel actions, person only). A revoked, disabled or expired key stops at sign-in (`includes/api/auth.php`); an owner without "Send e-mail" in their ceiling loses the scope.
- A key's drafts are not counted (`draft_app_id`, not `sent_app_id`). Mailbox removal drops the id and the limit.
- The screen is a manager screen (`validate_area_access(…, 'manager')`): a role 3 account never opens it.
- On a sandbox at 1440 and 390 px, light and dark, Workspace on and off: the drawer's Permissions tab with the row on, the confirm, Off then Save (columns '' / 0, "… is no longer allowed …" in the Site Log), On with one mailbox and 7 (columns `2` / 7, the "allowed" line): no overflow, no script error. Before the fix, Workspace off: no `#d_mail`.
- `check_api_schema.php` clean for the routes and `auth.me`.

## What was left?
- The daily limit counts mails, not addresses: one mail may carry up to `WS_MAIL_SEND_ADDRESSES`. As built ("mails a day", `workspace/app-mail-send.md`); a change would be the owner's, so not a fault here.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/workflow/bug-hunt-areas-app-mail-send.md, docs/memory/workflow/bug-hunt-areas-app-key-mail.md, docs/memory/api/app-mail-send-screen.md
