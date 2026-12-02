---
name: bug-hunt-areas-app-key-mail
description: Bug hunt of Application Access's Advanced e-mail row (2026-12-02): two faults fixed, a finding left to #12896, what read clean, the screens on a sandbox
---

## What was the area?
- Application Access: New application's steps, the drawer, the permission picker and its Advanced section ("Send e-mail without approval": switch, confirm, mailbox checklist, daily limit, Site Log lines). Start file `api/app-mail-send-screen.md`.
- Narrowed by the coordinator while it ran: the send gate, the daily limit and the mail queue (`app_mail_send.php`, the send routes of `api_mail.php`, `mail_queue*.php`, `messages_sends.php`) were the hunt of #12896.

## What did it fix? (tests/app_mail_send_hunt_test.php)
- With "Send e-mail" set to None or Read, the row still read On (switch, mailboxes, the day's count) while Save writes the columns off. `paint()` now shows Off with the reason; choosing Write again shows the kept choice.
- At 390 px Change and the switch beside the text left the On line a column a few words wide, five lines high. Change now sits under the line in the text column.

## What was found and left to the send route's owner?
- `GET /auth/me` named every listed e-mail mailbox in `box_ids`, also one the key's person may not send from; on the sandbox the key read allowed and was refused "You cannot send from this mailbox.". Fix: keep the list to `ws_mail_send_boxes()` of that person in `ws_api_mail_send_reach()`.

## What read clean?
- Create and update write the columns only through `api_app_mail_send_from_post()`; a refusal writes nothing; the Site Log line names the mailboxes and the limit; a hidden copy (not a key) posts nothing.
- The confirm: Allow needs the tick, a mailbox and 1 to 500; Cancel and Escape leave the row; the dialog sits outside both forms, so Return in it submits nothing.
- Screens at 1440 and 390, light and dark: New application step 2, the confirm, the drawer's Permissions tab, Sends with the "Sent by" pill: no overflow, no script error.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/api/app-mail-send-screen.md
