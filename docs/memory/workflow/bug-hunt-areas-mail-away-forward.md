---
name: bug-hunt-areas-mail-away-forward
description: Bug hunt of Workspace e-mail "I am away" and Forward as e-mail (2026-12-08): three fixes (past Away plan moved, away dates not redrawn, Forward on phone conversations), what read clean, what is left
---

## Which area was it?
- "I am away" in My e-mail settings (`includes/workspace/mail_away.php`, `awayPart()` in `assets/js/workspace_mail.js`, the API's `/workspace/mail/away`) and Forward as e-mail (`includes/workspace/mail_forward.php`, `forward()` / `newForm()` in `workspace_mail.js`, the pane's button). Memory: `workspace/mail-away.md`, `workspace/mail-forward.md`.

## What was fixed?
- A new away range after a past one moved the past range's "Away" plan to the new days, so the earlier absence vanished from My calendar. `ws_mail_away_plan_kept()` gives the old plan only while its range is not over.
- The drawer's Last day (set from First day) and Clear wrote only the hidden inputs, so the drawn date fields kept the old days. `awayDateShown()` redraws them.
- The E-mails reading pane offered Forward on WhatsApp and SMS conversations, and the form took the phone number as sender. The pane passes the box's transport, and `ws_mail_forward_source()` refuses a phone account's message.

## What was read and found clean?
- The input check (range, 366 days, a past last day, the text limit, the stand-in a team member and not the person), the decode, today in the person's zone, once per sender (same `to_list` and `body_text` as `ws_mail_auto_reply_send()` writes), the stand-in check, and the API's dry run sharing the drawer's check.
- Forward: ids, subject (`Fwd:` once, tag dropped), the quote cut, files within 10 and 20 MB, the source read again on send, the line under the source card, and Undo send deleting a forward's line with the mail's messages.

## What is left?
- The pane's "Add to my calendar" is also offered on phone conversations (`ws_personal_plan_mail_pane()`, outside this area): a `bug` issue.
- The quote's Date is written in the site's time zone, not the reader's. It was not changed.
