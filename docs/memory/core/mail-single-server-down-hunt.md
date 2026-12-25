---
name: mail-single-server-down-hunt
description: Bug hunt of single e-mails while the site's mail server refuses or does not answer (2026-12-22, #18230): what waits, what is lost, what the screens say; what read clean, the open issues
module: mail_queue
---

## What was fixed? (#18230)
- A send waited up to PHPMailer's 300 s for the connection and again for each answer: `pg_smtp_tls_waits()`, `platform/smtp-port-repair.md`.
- Application decision e-mails: an entry whose e-mail was refused (no scheduled job, so it goes at once) was marked mailed and the screen said sent. Now `pg_application_mail_send_rows()` gives the claim back: `mailed_at` 0, no audit line, no result shown to the submitter, and the screen says which still wait with the server's reason. A failure that may pass ends the run; an address the mailer refuses does not.
- The staff notices of a sign-up and a membership activation, and the affiliate sign-up's three e-mails, were sent in the request and lost when refused: now `'queue' => true`.
- The recurring payments job's "profile ended" e-mail (`platform/recurring-payment-job-hunt.md`).
- Create User with a refused invitation pointed only at "Forgot password", which the same server mails: the notice now carries the link (`core/admin-new-account-email-link.md`).

## Which e-mails are sent at once on purpose?
- Those whose sender reads the answer on the screen: the passkey code, the notes PIN code, Reset Password & Send Link, Create User, the Reply card, the privacy answer, e-mail a friend, the ERP documents. Each says it was not sent and changes nothing it could not repeat.

## What read clean?
- Site form (confirmation, staff notice), order receipt, comment and answer notices, password reset (the same sentence for every address), tickets, store credit, referral: queued; the action is stored before the e-mail and does not depend on its answer.
- A reset link lives 24 hours and the queue's last attempt comes after about 9, so no attempt mails a dead link.
- Back-in-stock and freed-place notices give their claim back when the e-mail was refused.
- Application reminders ignore the answer, but run in the general job, where the queue takes them.

## What was left?
- A refused e-mail with no scheduled job, the notice through a dead server and the day's one confirmation: `core/mail-refused-kept.md`.
- The order cancellation, "Gift card error", "Recurring profile error" (Sage) and "New site chat message" e-mails are queued since #18718, before (#18247) they were sent in the request (`core/mail-single-sends.md`).
- Issue: #18251 (the API's new user).

Related: docs/memory/core/mail-queue-sending-hunt.md, docs/memory/core/mail-failure-reason.md
