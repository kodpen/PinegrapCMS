---
name: site-walks-left-untried-hunt
description: Bug hunt (2026-12-28, #22890) of what the last mail, form, contact and site walks named and did not walk: which line was run and how it came out, what was fixed, what stays untried
module: mail_queue, email_preference_lists, preorder_access
---

## What was fixed?
- An applicant's erasure left the notice the office got about their application, with their name and answers, in the sent mails: `erasure-sent-copies.md`. Confirmed on a sandbox.
- "Your pre-order is out" went to the address typed at the checkout months before, not the contact's present one: `commerce/order-mails-contact-address.md`. By unit test only.
- E-mail Preferences open in two tabs: the older tab's save put the old e-mail address back: `email-preferences-list-tick.md`. Confirmed on a sandbox.

## Which lines were run on a sandbox and read clean?
- `designer/town-job-board-hunt.md`: two alerts on one address, one left, the other still comes; a record approved days after it was sent, and the mail about new records.
- `core/choir-orchestra-hunt.md`, `designer/recipe-site-hunt.md`, `designer/magazine-for-subscribers-hunt.md`, `platform/busy-news-day-hunt.md`: a newsletter with double opt-in, campaigns sent into a mail sink, one-click unsubscribe, signing up again, an old confirm link, one address signed up twice.
- The same files, the page cache on: a corrected title, a planned, drafted and deleted article show at the next request; a planned one appears once its minute passed and the general job ran.
- `core/customer-address-changes-hunt.md`: a contact import by address keeps an unsubscribed address out, the "agreed" switch on or off.
- `platform/page-cache-forms-hunt.md`: a form's page edited while a visitor has it open: a field removed, made required, a choice renamed, the form switched off, the page renamed.
- `core/import-users-hunt.md`: an imported member's mail, set password link and first sign-in. Every box of E-mail Preferences is locked and unticked although campaigns come: the address is unproven, and the page offers "Confirm my address" (`email-answers-unproven.md`).

## Which lines did a later hunt or fix cover?
- A fee given back: `custom-form-fee-taken-back.md`, `custom-form-fee-ended.md`. Erasure by a request: `privacy-centre-hunt.md`.
- The cart in two tabs: `one-person-two-tabs-hunt.md`. A leaver's work: `user-hand-over.md`.
- `core/school-term-hunt.md`: a draft from last term is refused while the programme is "Planned" (`edit_submitted_form.php`, `pg_application_submit_refusal()`). Read only.

## What stays untried, and why?
- A real mail server, card payment, text message, push service or CDN: none is called from a sandbox.
- Not reached: course mails, Undo of an address change in the Workspace, the designer beside page settings, a mayor who only reads, a mail to a customer whose language is no longer served, "Your pre-order is out" sent by the real job.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/workflow/untried-work-hunt.md
