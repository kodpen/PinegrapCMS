---
name: bug-hunt-areas-mail-triage
description: Bug hunt of e-mail triage (Pinegrap AI's suggestion) and the Sent folder read from the mail server, 2026-12-08, #14351: four faults fixed; what read clean, what was left
---

## What was the area?
- `includes/workspace/mail_triage.php` and `mail_sent_folder.php` with `tests/workspace_mail_triage_test.php` and `tests/workspace_mail_sent_folder_test.php`; `mail_fetch.php` read only. `mail.php`, `mail_status.php` and `workspace_mail.js` were held by #14339 and only read.

## What did it fix? (#14351)
- Triage: an @everyone or @herkes in the model's words, the draft's block too, rang the whole channel, and a typed @username or agent handle became a mention. The words come from the customer's mail. `ws_mail_triage_plain()` puts a word joiner after a word's `@` (`workspace/mail-triage.md`).
- Sent folder: an answer written in a mail program before the job read the customer's mail left the card Open, not "Answered", since `last_in_at` is the read time. The customer's mail is timed by its own Date now (`workspace/mail-sent-folder.md`).
- Sent folder: a forward to a colleague keeps the thread's headers and was taken as an answer: Answered and waiting while the customer had nothing. Only a mail the customer got changes the conversation.
- Sent folder: `pg_mail_parse()` reads no Bcc, so a customer in Bcc never matched the subject tag and `bcc_list` stayed empty. `ws_mail_sent_bcc()`.

## What read clean?
- Triage: the switch and its form field, the due check, the queue and its shutdown run (at most 5), the hold check, the prompt (data block, 6,000 characters), the parse (status, member, lengths), the body under `WS_MESSAGE_MAX`, the draft's block and its offer.
- Sent folder: the plan and position (reset, UIDNEXT missing), known Message-IDs, the download cap, the stop on `not_saved`, the tag and thread match, the item's columns.

## What was left?
- A Sent mail whose conversation's channel is archived is passed over and its UID counted done, so it never comes in after the channel is unarchived. Stopping would hold the whole Sent folder for one channel; left as it is.
- An answer to a customer mail the job has not read yet (held, or past the run's look) finds no conversation by its headers and is passed over unless its subject keeps the tag.
- An answer sent to the customer's Reply-To address, not the From the conversation keeps, is no longer counted as an answer (kept under the card only). The Reply-To is not stored.
- No AI key and no IMAP server were reached from the cloud session.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/workspace/mail-triage.md, docs/memory/workspace/mail-sent-folder.md
