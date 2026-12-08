---
name: bug-hunt-areas-mail-compose-check
description: Bug hunt of 2026-12-08 on a person's own e-mail signature, the recipient suggestions of New e-mail and Reply by e-mail, and Check e-mail: what was read, the two faults fixed, what was left
---

## What was read?
- `includes/workspace/mail_signature.php`, `mail_suggest.php`, `mail_check.php`, their parts of `assets/js/workspace_mail.js` (`suggest()`, `check()`, `signatureLines()`, `mySettings()`), the `ws_mail_suggest`, `ws_mail_check` and `ws_mail_my_settings*` actions, and their tests. `mail.php` and `mail_fetch.php` read only.

## What was fixed?
- Recipient suggestions read every item of each box the person sends from, so a box route keeping mail in a channel the person does not read gave its correspondents' addresses away in To, Cc and Bcc. Now only items of conversations in channels the person reads (`ws_mail_suggest_items_sql()`, `workspace/mail-suggest.md`).
- Check e-mail: a box that failed and was pressed again within the 15 s gap was counted as read, so the line said "No new e-mail". Now its last failure is listed with the Mailboxes card words (`ws_mail_check_last_failure()`, `workspace/mail-check.md`).

## What read clean?
- The own signature: the input rules, NULL for empty, the "-- " lines in PHP and the script alike, Send again reading the signature of the item's writer.
- The suggestion word, list parsing, merge, cap, bounce mark, the latest-answer rule in the script; the press limit, the budget and the lock of Check e-mail.

## What was left, and why?
- A contact's name matches only from the start of its first or last name field, not of each of its words (a two-word first name): a small gap, not a fault a user is likely to report.
- `ws_mail_check_boxes()` reads at most 50 IMAP boxes before keeping those the person reads: only a site with more than 50 boxes could miss one.
