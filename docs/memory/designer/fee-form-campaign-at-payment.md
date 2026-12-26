---
name: fee-form-campaign-at-payment
description: A form that takes a fee starts its "custom form submitted" e-mail campaigns when the record is marked paid, with the form's mails, once; the delay counts from the payment, an unpaid record starts none
module: form_payments, form_finish, form_submitted_mail
---

## When does a campaign on "custom form submitted" start for a form with a fee?
- Architect (2026-12-26): when the record is marked paid, in the place that sends the form's mails then (`pg_form_payment_mark_paid()`), because somebody who never pays has completed nothing. A form without a fee, and a fee that comes to nothing, start it at the send.
- Once: the payment's UPDATE holds `paid_at = 0`, so a payment's message that comes twice starts nothing twice.
- "N days after" counts from the payment. A record deleted unpaid starts none; an offline payment waits until staff record it.

Related: docs/memory/designer/custom-form-payment.md, docs/memory/api/form-submitted-source.md
