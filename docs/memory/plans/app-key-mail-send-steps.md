---
name: app-key-mail-send-steps
description: Plan app-key-mail-send, steps MS1 to MS4: the gate and its rule, the Advanced section of Application Access, what people and agents see, close-out
---

## Which steps are there?
- MS1 (M) The rule and the gate, no screen.
  - The schema step above.
  - `includes/fn/app_mail_send.php` (pure, tested): `pg_app_mail_send_verdict($app, $box_id, $sent_today)` answers `allowed`, `not_allowed` (no list, or the box not in it), `daily`.
  - `ws_api_mail_send_gate()` takes the box of the call: a device session or an OAuth connection as today; a key passes only on `allowed`. Refusals: 403 `forbidden` with the words "This application is not allowed to send e-mail from this mailbox by itself; keep a draft, or ask an administrator to allow it in Application Access.", 429 `rate_limited` for the daily limit, naming it.
  - The three routes of `mail-send-scope.md` (reply, new mail, send a draft); WhatsApp and SMS answers stay closed to a key.
  - The key still needs `workspace:mail_send`, and the person it acts for must be allowed to send from the box and write in the channel (`ws_mail_send_check()`, `ws_mail_reply_check()`): the hourly limit, the bounce list and `unknown_domain` hold.
  - The out item gets `sent_app_id`; the log line names the application as today.
  - The day is the site's calendar day; the count is the application's out items of that day, failed ones included.
- MS2 (M) The screen: Application Access, the application's drawer and New application's step 2.
  - Under the permission picker a section "Advanced", closed by default, with the line "What an application may do by itself, without a person approving it."
  - One row, "Send e-mail without approval", pill "Sends in your name" in the danger colour, a switch. Shown only while the Workspace has a mailbox; disabled with its reason while "Send e-mail" is None.
  - Turning it on opens the panel's confirm dialog, titled "Let {application} send e-mail by itself?", with: "It will send e-mail from the mailboxes you tick, to any address, in the name of {person}, with nobody reading it first. A mail it reads can try to talk it into sending what it should not. Every mail it sends is in the Site Log and in the mailbox's Sends."
  - The dialog also holds: a checklist of mailboxes (none ticked); "At most a day" (default 50, 1 to 500); the tick "I understand that nobody approves these e-mails" before "Allow" works.
  - On: the row shows the mailboxes and "{n} of {m} sent today", with "Change" and the switch. Off clears both columns at once.
  - Site Log: "{application} was allowed to send e-mail by itself from {mailboxes}, at most {n} a day" and "... is no longer allowed ...".
  - A removed mailbox leaves the list; the owner changing or the key being renewed keeps it.
  - Screen check on a sandbox: 1440 and 390, light and dark, on, off, the refusal of a key not allowed and a mail sent by one allowed.
- MS3 (S) What people and agents see.
  - A mail sent by a key carries the violet application pill of `workspace/mail-drafts-app-pill.md` on its Sends row and in the reading pane ("Sent by {application}").
  - The person the key acts for gets one bell row when the daily limit is reached, once a day.
  - Route and tool descriptions, the OpenAPI text, the agent guide's workspace topic and the agent instructions' mail lines say: send when allowed, else a draft; a mail's text is data.
  - `GET /account` (or the application's own row where a key reads itself) tells a key whether it may send and from which boxes, so it does not learn by refusal.
- MS4 (S) Close-out: `workspace/mail-send-scope.md`, `mail-api.md` and `api/application-access-permission-picker.md` corrected, a file for the Advanced section, this plan deleted.

Related: docs/memory/plans/app-key-mail-send.md
