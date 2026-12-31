---
name: mail-several-recipients-hunt
description: Bug hunt (2026-12-31) of a mail to several people when one address is bad: what was fixed, what read clean, what was left
module: mail, mail_queue
---

## What was the area?
- `includes/mail/recipients.php`, `message.php` and `smtp.php`, and what calls them from `email()` (`includes/fn/mail.php`) and the mail queue (`includes/fn/mail_queue.php`): To, Cc and Bcc mixed, one address malformed or refused, the retry that follows.

Related: docs/memory/core/mail-one-bad-recipient.md, docs/memory/core/mail-queue-permanent-errors.md
