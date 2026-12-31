---
name: mail-several-recipients-hunt
description: Bug hunt (2026-12-31, #23919) of a mail to several people when one address is bad: what was fixed, what read clean, what was left
module: mail, mail_queue
---

## What was the area?
- `includes/mail/recipients.php`, `message.php` and `smtp.php`, and what calls them from `email()` (`includes/fn/mail.php`), the mail queue (`includes/fn/mail_queue.php`) and the Workspace (`includes/workspace/mail_send.php`).
- Tried on a sandbox against a stand-in SMTP server that answers by the address: 550, 451 always, 451 once, a line dropped at RCPT, a refusal or a dropped line at DATA. How: `docs/memory/platform/every-mail-sent-hunt.md`.

## What was fixed? (the behaviour now: `mail-one-bad-recipient.md`)
- An address whose domain is in letters never reached Postmark, Mailgun, Brevo or Resend: PHPMailer keeps it aside until it writes the message, and `email()` answered true. A malformed one stopped the mail to everybody, six tries long.
- The customer's address refused for now, a colleague in Cc: the colleague got a Workspace mail again at the next try, and again at Send again.
- "An e-mail to buyer@… was given up", the bell and the notice to the sender named the buyer, who had the mail, when the shop's copy was lost. The Sends list showed the row beside the buyer too.
- The buyer bounced while the shop's copy waited: the copy was suppressed.
- A bad reply address was logged as a recipient the mail did not reach.

## What read clean?
- To, Cc and Bcc mixed with the refused one first, last or alone: each who can have the mail gets it once; a 451 that passes gets it at the next try; 550 beside 451 leaves only the 451 waiting.
- Refused at DATA after every RCPT, or the line dropped at RCPT or DATA: nobody counts as having it and all are tried again. A server that took the message and dropped the line before its answer sends twice; that cannot be told apart.
- The same address in other capitals, with blanks, in To and Bcc: one copy. A name with a comma in a Workspace address field. A list typed into a Bcc setting is refused by its screen; stored, it is left out and logged.
- PHP `mail()`: one hand-over for all, a malformed address left out. With no job running a 451 beside a sent mail is a log line only, as decided in `mail-one-bad-recipient.md`.

## What was left?
- The writer of a Workspace mail is not told that one of several was refused: #23920.
- Send again on a site without a job sends to those in Cc again: the failed mail has no queue row to read from.
- A malformed address is logged once more when the row for the rest leaves.
- A service that refuses the whole message for one address, or takes it and names inactive ones in its answer, was read in the code only: no live account.

Related: docs/memory/core/mail-one-bad-recipient.md, docs/memory/core/mail-queue-permanent-errors.md
