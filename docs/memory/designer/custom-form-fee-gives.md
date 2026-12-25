---
name: custom-form-fee-gives
description: What a form with a fee gives (account, private folder, membership, group, key code), it gives when the payment is recorded; where it waits meanwhile
module: form_gives
---

## When does a form with a fee give what it gives?
- What a form with a fee gives, it gives when the payment is recorded: online, or an offline payment recorded by staff. A form without a fee gives at Submit.
- `pg_form_payment_mark_paid()` is the one place that gives it.

## Where does it wait until then?
- In `forms.gives_waiting`, written only by `pg_form_gives_keep()`.

Related: docs/memory/designer/custom-form-payment.md, docs/memory/designer/custom-form-finished-later.md
