---
name: base-currency-move-balances
description: What the base currency move writes on gift cards, store credit, unpaid commissions and recurring commission profiles, and how each row is converted once
module: base_move
---

## Which balances does the move convert?
- `gift_cards` amount and balance (gift cards and store credit), `commissions.amount` not yet paid, `recurring_commission_profiles.amount`, at the move's rate with `pg_base_move_amount()`.
- A Givex balance is kept at the service and is not touched.

Related: docs/memory/commerce/base-currency-move-job.md, docs/memory/commerce/base-currency-move-parts.md
