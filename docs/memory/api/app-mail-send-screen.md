---
name: app-mail-send-screen
description: Application Access, the Advanced section under the permission picker, "Send e-mail without approval": the confirm, what the save writes, the Site Log lines, a removed mailbox
module: app_mail_send
---

## Where is it drawn?
- `includes/api/app_mail_send_view.php`: under the permission picker of the drawer's Permissions tab (`d_mail`) and New application's step 2 (`n_mail`), a `details.pg-start-advanced` "Advanced", closed (the drawer opens it while the application is allowed), line "What an application may do by itself, without a person approving it." Since #12790.
- Drawn only while there is an e-mail mailbox (`api_app_mail_send_box_list()`; WhatsApp and SMS boxes are not offered), with the Workspace on or off: the list asks the mail gate `ws_mail_on()`, as the send routes do (`workspace/mail-workspace-off.md`). Shown for a key only (kind `server`); a hidden copy posts nothing and the save leaves the columns alone.
- Before #13132 the list asked `WORKSPACE_ENABLED`: with the Workspace off no key could be allowed, and one allowed before kept sending with no row to turn it off.

## What does the row do?
- "Send e-mail without approval" (Turkish "Onay beklemeden e-posta gönderimi"; "Onaysız e-posta gönderme" read as the order not to send, #13132), pill "Sends in your name" (rose), a `pg-switch`. Disabled with "Choose Write for "Send e-mail" in the permissions above first." while the row `workspace_mail` is not Write.
- Turning it on, or "Change", opens `#api_mail_send_dialog` (`pg-confirm`): "Let {application} send e-mail by itself?", the risk text naming the person (the application's owner; New application: the signed-in user), a checklist of mailboxes (none ticked first), "At most a day" (50, 1 to 500), "I understand that nobody approves these e-mails". "Allow" (danger) works only with the tick, a mailbox and a limit in range. The result reaches the row after the dialog closed.
- Off (the default): "Off: it keeps drafts, and a person sends them."
- On: "From {mailboxes} · {n} of {m} sent today" (`api_app_mail_send_sent_today()`), Change and the switch. Off clears both columns at once, no confirm.

## What does the save write?
- `api_app_mail_send_from_post()` with the pure `pg_app_mail_send_posted()`: off, a non-key or no `workspace:mail_send` among the posted scopes write `''` / 0; on needs a still existing mailbox and `pg_app_mail_send_daily_in()`. A refusal writes nothing (create and update branches of `api_settings.php`).
- Site Log (`pg_app_mail_send_change()`): "{application} was allowed to send e-mail by itself from {mailboxes}, at most {n} a day" when turned on or changed; "{application} is no longer allowed to send e-mail by itself".
- A new secret or another owner keeps the columns. Removing a mailbox (`ws_mail_box_remove_write()`) runs `pg_app_mail_send_drop_box_queries()`: the id leaves every list, an application left with none gets limit 0.

## Tests?
- `tests/app_mail_send_test.php` (limit, posted values, keep, change, removal queries). The screen was opened on a sandbox: see the Screen check of #12790.
