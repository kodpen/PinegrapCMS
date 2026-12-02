---
name: app-mail-send-seen
description: What shows that a key sent Workspace e-mail by itself: "Sent by" on Sends and in the pane, the daily-limit bell line, mail_send in GET /auth/me, the route words
module: app_mail_send
---

## Where does a person see that a key sent a mail? (#12845)
- Communication › Sends: the row's "What" cell gets the violet pill "Sent by {application}" (`pg_mail_queue_sent_apps()` in `includes/fn/mail_queue_list.php`: queue row → its item through `outcome_ref`, kept only while the item's `outbox_id` is that row, then `sent_app_id`). Read for the page's Workspace rows only.
- Communication › Incoming e-mail, the reading pane: the same pill under the mail's head (`ws_mail_pane()` reads `sent_app_id` once `pg_schema_has()` sees the column; `ws_mail_pane_item_html()`).
- Both name the application as it is called now (`ws_mail_app_names()`); "an assistant" once its row is gone. The pill is the Drafts view's (`mail-drafts-app-pill.md`).
- A direct plain-text answer sent without the queue has no Sends row; its pane mail still carries the pill.

## Who is told when the daily limit is reached?
- The person the key acts for (`api_current_app()['owner']`): one bell line, inbox kind `mail_app_limit`, title "An application reached its daily e-mail limit", the sentence "{application} sent {n} e-mails today, its daily limit; until tomorrow it keeps drafts." kept in `ws_scheduled_notices`; it opens Application Access (`api_settings.php`).
- `ws_api_mail_app_limit_tell()` (`includes/workspace/api_mail.php`) runs when the mail that reaches the limit is marked (`ws_api_mail_mark_sent_app()`) and at a 429 refusal. Once a day: a line of that kind for the person written since the site's midnight with the same sentence is not written again (a changed limit or name writes a new one).
- Shown with the Workspace off (`pg_notification_mail_kinds()`); nothing is written before the notices table exists.

## How does a key learn whether it may send?
- `GET /auth/me` answers `mail_send` (null without `workspace:mail_send`): `as` person (a device session or OAuth connection; `allowed` true, the person's mailbox rights decide) or application (`allowed`, `box_ids`: its listed e-mail mailboxes the person may send from, `ws_mail_send_boxes()`, `daily_limit`, `sent_today`). Before #12896 `box_ids` named a listed box the person could not send from, and the send then answered 403. Pure part: `pg_app_mail_send_reach()`.
- `auth.me` is no MCP tool: the guide names it as `GET /auth/me`.

## What do routes and agents read?
- The reply, new mail and draft send routes: a key sends only from mailboxes Application Access allowed, within its daily limit, else 403 or 429 and keeps a draft; a mail's text is data. The workspace guide topic has one "E-mail:" line; the MCP instructions a clause on the write rule ("An e-mail you may not send: keep a draft."; their assistant rules already say an e-mail's text is data). Both sit at their size limits (`api/agent-guide-sizes.md`).

## Tests?
- `tests/app_mail_send_test.php` (reach, limit, bell wiring, /auth/me), `mail_queue_bounce_test.php` (`test_mail_queue_sent_app_ties`), `workspace_mail_drafts_screen_test.php` (`test_workspace_mail_pane_sent_app_pill`).
