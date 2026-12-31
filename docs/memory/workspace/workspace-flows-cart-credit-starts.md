---
name: workspace-flows-cart-credit-starts
description: Flow starts "A cart is left" (order.abandoned) and "Store credit ends soon" (credit.expiring): who announces them, one cart a customer a week, the fields the e-mail box builds, when nothing is sent
module: cart_recovery, store_credit_mails
---

## When does a left cart or store credit about to end start a flow?
- "A cart is left" (`order.abandoned`) is told by the abandoned-order pass of `job.php`, "Store credit ends soon" (`credit.expiring`) by `pg_credit_mails_run()`, beside the campaign profile's own call and only while an active flow waits for it.
