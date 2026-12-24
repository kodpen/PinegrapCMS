---
name: counter-sale-cash-rounding
description: A counter sale paid in cash is rounded to the smallest coin of the currency it is paid in: which payments, whose rule, what stands in the ERP, the switch
---

## What is rounded at the till?
- Architect (2026-12-24, after Shopify POS): cash only, on the total after tax. The order and its invoice keep their amount; the difference stands apart as a `writeoff` row of `erp_account_transactions` told apart by its own `doc_type`.
- Card, bank transfer and every other payment stay exact. A split payment rounds its cash part only. A refund paid in cash is rounded by itself.

## Whose rule holds?
- The currency the cash is paid in, not the shop's country. The euro alone goes by the shop's country. TRY has no such rule.
- One list in one place, the official source and the day it was read beside each line.

## Can a shop switch it off?
- Yes: a row in `config_text`. It is on wherever the list has the currency, on a running site too.

## Where does the difference show?
- Profit and loss has a line of its own, "Cash rounding", which may be a gain or a loss. It is not under "Small remainders given up", and `erp_remainder_limit` does not gate it.

Related: docs/memory/commerce/counter-sale-overview.md, docs/memory/erp/erp-close-remainder.md
