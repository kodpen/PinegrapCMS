---
name: bug-hunt-areas-workspace-mail-send
description: The bug hunt of sending Workspace e-mail through the mail queue (mail_send.php and New e-mail), 2026-12-01, #12706: three faults fixed, what read clean
---

## What was the area?
- `includes/workspace/mail_send.php` (recipients, an answer's headers, files, a failed send) and the New e-mail drawer that uses it (`mail_compose.php`, `compose()` in `workspace_mail.js`); given from `bug-hunt-areas-15.md` (`workspace-mail-send`). Start file `workspace/mail-send.md`.

## What did it fix? (#12706, tests/workspace_mail_send_hunt_test.php)
- An address pasted from a mail program, "Ali Veli <ali@example.com>", was refused as "ali is not an e-mail address.". `ws_mail_send_addresses()` now takes the address in the brackets and drops a quoted name, which may hold a comma.
- A file of the mail that could not be read when it left (its Files row deleted, the object store not answering) was skipped by `email()`: the mail left without it and the card read "Sent by e-mail". Now `ws_mail_send_dispatch()` marks it Not sent, "The file … could not be read, so the e-mail was not sent.", with Send again (`ws_mail_send_files()`).
- A mailbox switched off or deleted still sent a mail waiting for Undo send or Send later, and Send again. Now `ws_mail_send_dispatch()` fails it with the answer's reason (`ws_mail_send_box_on()`), and Send again is refused while the mail stays Not sent.

## What read clean?
- The input checks (20 addresses, each once in its first field, subject, text, 10 files of 20 MB), the bounce list and the hourly limit, the unknown-domain warning and Send anyway, the field a refusal marks.
- An answer's subject and threading headers, the outcome handler's rules, the orphan run, Send again's one press, the badge and the `mail_unsent` line.
- On a sandbox: New e-mail light, dark and 390 px drew clean (no overflow, no script error); a pasted "Ali Veli <ali@example.com>" was kept as the address; a mailbox switched off before an Undo send mail's time failed it with the reason and told the writer. Not run: a mail server.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/workspace/mail-send.md, docs/memory/workspace/mail-send-outcome.md
