---
name: payment-unanswered-mark-gateways
description: How the six frozen card gateways of submit_order.php tell the unanswered-payment mark what came back; what of them is outside it
module: payment_unanswered
---

## What of the six frozen gateways?
- Two lines each in `submit_order.php`: `pg_payment_unanswered_no_answer()` where no answer came, `pg_payment_unanswered_refused()` before the error is told. Nothing else changes (`payment-driver-layer-decisions.md`).
- Payflow Pro over COM or `pfpro` has no cURL number: no answer there always counts as unclear.
- Recurring profiles asked for after the order is placed are outside the mark.

Related: docs/memory/commerce/payment-unanswered-mark.md, docs/memory/commerce/payment-driver-layer-decisions.md
