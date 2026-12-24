---
name: custom-form-fee-ended
description: A form fee that went back (refunded or cancelled order): what the record's screen, the Paid field of the form views and the API's paid, paid_at and fee_ended say
module: form_payments
---

## What does a record say once its fee went back?
- Every reader asks one rule, `pg_form_payment_ended_sql()` with `pg_form_payment_state()`: `refunded` once the whole amount went back, `cancelled` for a cancelled order whose money did not, else what `forms.paid_at` says. `forms.paid_at` itself is never cleared: it is the history of the payment.

Related: docs/memory/designer/custom-form-payment-staff.md, docs/memory/designer/custom-form-payment.md
