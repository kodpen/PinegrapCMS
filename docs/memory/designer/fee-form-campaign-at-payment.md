---
name: fee-form-campaign-at-payment
description: A form with a fee starts its "custom form submitted" e-mail campaigns at the payment, once; the delay counts from it; what a flow made of such a profile starts on
module: form_payments, form_finish, form_submitted_mail, campaign_profile_flow
---

## When does a campaign on "custom form submitted" start for a form with a fee?
- Architect (2026-12-26): when the record is marked paid, in the place that sends the form's mails then (`pg_form_payment_mark_paid()`, `pg_form_payment_campaigns()`), because somebody who never pays has completed nothing. A form without a fee, and a fee that comes to nothing to pay, start it at the send.
- Transactional and commercial profiles alike; consent is asked as before.
- Once: the payment's UPDATE holds `paid_at = 0`, so a payment's message that comes twice starts nothing twice.
- "N days after" counts from the payment. A record deleted unpaid starts none; an offline payment waits until staff record it. A record without a contact starts none, as at the send.

## Which doors keep to it?
- The page (`custom_form.php`), a saved record finished (`pg_form_finish_send()`), and a record staff type in or complete (`pg_send_custom_form_notifications()`): none at the send while the record has a fee order.
- A typed record's campaigns start at its payment whatever "Send notification e-mails" said, as its e-mails do.
- The API's and the assistant's records write no fee order (`designer/typed-submission-fee.md`), so theirs start at once. So do those of a record a product's order makes: the product's price was paid.
- An address over its daily limit: the campaigns go at the payment, with the form's e-mails (`waf/form-limit-mail-held.md`).
- The commercial mail made up at the press on the double opt-in link: none while the fee is owed, and a paid record counts from its payment (`pg_form_submitted_mail_submissions()`).

## Are the events announced then too?
- `form.submitted` is announced at the send, with a fee owed or not; `form.paid` at the payment (both seen on the webhook queue, sandbox).

## What does such a profile become as a flow?
- `pg_form_payment_campaign_start()` says when a form's campaigns start: '' (no fee, at the send), `always` (the fee is the product's price, at the payment), `maybe` (the amount is read from an answer and may come to 0, or a product's order makes records on the form).
- `always`: the flow starts on `form.paid`. `maybe`: the profile stays a profile, with the reason in the report, as a flow starts on one event only.
- On an `always` form a record of the API or the assistant starts the profile but not the flow: it is never paid.
- A flow made while the form had no fee keeps its start on `form.submitted` when a fee is set later.

## Tested?
- `tests/form_campaign_payment_test.php` (SQLite), `tests/form_submitted_mail_test.php`, `tests/campaign_profile_flow_test.php`.

Related: docs/memory/designer/custom-form-payment.md, docs/memory/designer/custom-form-mails.md, docs/memory/core/campaign-profile-flow-map.md
