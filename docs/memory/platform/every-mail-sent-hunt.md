---
name: every-mail-sent-hunt
description: Bug hunt (2026-12-29, #23522) of every kind of mail, each sent once on a sandbox and read raw: how to send them all again by a program, what was mended, what was left
---

## How are all mails sent again by a program?
- Make a sandbox (`tools/setup_sandbox.sh`): its site lives in the network namespace `pinegrap-8000`, which holds only loopback. Prove first that nothing leaves: `ip netns exec pinegrap-8000 curl -m 5 https://example.com` must fail.
- In that namespace run a small SMTP server on 127.0.0.1:2525 that writes each message to a file with its envelope, answers 550 to `refused@` and 451 to `later@`; point the SMTP constants of `data/config.php` at it (never commit that file).
- Program: `ip netns exec pinegrap-8000 php x.php` that goes to `pinegrap/`, sets the `HTTP_HOST` / `REMOTE_ADDR` keys of `$_SERVER`, requires `init.php`, calls the function the screen or the job calls, then ends with `pg_mail_queue_run()`: most mails wait in `mail_outbox`.
- Jobs: `php <job>.php --now` from `pinegrap/`. Pages: a cookie-holding client that GETs the form, waits six seconds (the forms refuse a faster post) and posts it with its button's name.
- Read by program: Subject, From, Reply-To, To, envelope, both text parts; flag `^^`, `{`, `Array`, `&amp;`, an ISO date, an empty greeting and lines over 998 bytes. Set the panel to Turkish and the site to English, order once on a German page: a wrong reader's language then shows at once.

## What was mended?
- One bad address stopped or repeated the mail to the others: `core/mail-one-bad-recipient.md`.
- A volunteer without a name paused or left as " left the programme": the address stands for the name (`_pg_volunteer_row_name()`).
- Prototype approval mails wrote `2026-12-30`: `designer/prototype-approval-mails.md`.
- The unsubscribe footer of marketing mails about no order came in the panel's language: `commerce/order-campaign-mails-language.md`.

## What was read and found right?
- Orders, returns, refunds, shipping, gift cards, proofs, withdrawal, tickets, wait lists, stock back; membership warning and activation; passwords, passkeys, moved address; volunteers, bookings with `.ics`, queue, events, jurors, surveys.
- ERP documents, overdue mails, accountant pack (PDFs opened); Workspace replies, scheduled mail, reminders, approvals; privacy, firewall and failure notices; campaigns with an opted-out contact, abandoned, completed and product ordered profiles, chat offline mail.

## What looks like a fault and is not?
- "Hello ," for a booking without a name: the booking page, the panel and the API ask for it.
- "the page X of  on": only when a program makes an approval link for a style that is no visual design.
- An order's receipt and the new account mail that do not arrive: they wait in `mail_outbox` for the general job, or go after the answer.
- Times follow the site's clock format in every language; a campaign weeks late is paused, not sent.
- A mail to a friend has sender and friend in one To: its text names the sender's address anyway.

## What was left or not tried?
- Left: the contract attached to a German order has German headings over the shop's English template text; the "EU VAT rates changed" staff mail writes ISO dates.
- Not tried: `recurring_payment_job.php` (asks PayPal), Mailchimp, the reply to a comment from the fediverse, the Site keeper's mails.

Related: docs/memory/platform/mail-notice-links-hunt.md, docs/memory/core/site-mails-as-read-hunt.md
