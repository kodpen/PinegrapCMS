---
name: mail-send-later-hunt
description: Bug hunt of Send later and blocking a sender, screen and API (#15322): what was fixed, what read clean, what was left
---

## What was fixed?
- Cancel sending, Send now and the job's release changed the item without touching its card: every reader kept "Sends at …" after a cancel. `ws_mail_later_cancel()` and `ws_mail_later_release()` now call `ws_message_touch()`, as Send again and the queue's outcome do.
- The E-mails screen redrew only the pane after Send now, Cancel sending, an answer from the pane's drawer and a New e-mail from the toolbar; the list row kept "Sends later" or missed the new row. They now call `refresh()` (`workspace_mail.js`).
- API `send_at` was written out in the person's zone and parsed back: the repeated autumn hour left an hour early. `ws_api_mail_send_at($value, $now)` keeps the moment (`mail-api-later-blocks-signature.md`).
- Send now left "Remind me if no answer comes" on the old time (`mail-no-answer.md`).
- The API's `view=unsent` description now names `later`.

## What read clean?
- `ws_mail_later_parse()` (gaps, 5 minutes, 60 days), the panel's zone, the job's fate and hold, Undo's claim, cancel's 403/404/409 order, the dry runs.
- Blocking: `ws_mail_block_decide()` already refuses a delivery failure (its `user_id`), a phone box, a sent or blocked mail; the API answers 404 outside the channels read. The Blocked view, Move to the inbox, Allow again on the Mailboxes card at 1,440 and 390 px.

## What was left?
- Issue #15327: the card's "Sends at …" badge runs past the card at 390 px (needs `backend.src.css`).
- The pane has no Send again for a cancelled mail (it is the card's, `mail-screen-pane.md`), though Cancel's notice names Send again.
- The Blocked senders list writes its date with `date('d.m.Y')` in the server's zone.
