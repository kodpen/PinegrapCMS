---
name: order-returns-credit-ceiling
description: A return's refund as store credit gives at most what is left on the order once the ERP card paid some back by hand, on View Return and an assistant's card; no warning about a record
module: returns, return_refund_less
---

## How much store credit can a return's first refund give?
- At most what is left on the order by `pg_order_refund_left()`, the measure of every other refund, plus the gift card part still owed. Of 93.30 with 21.65 paid back by hand, 71.65; with all of it paid back, nothing. Architect (2027-01-01, channel message 14604).
- A refund recorded as made another way asks nothing, as before.
