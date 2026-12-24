---
name: erp-transfer-two-currencies
description: A transfer between tills of two currencies takes what left and what arrived: which currency, amount and base figure each row keeps, and what the rate did between them
---

## What does a transfer between two currencies keep?
- Both amounts: what left the From till and what arrived in the To till. Each row of the pair holds its own till's currency, amount, rate and `amount_base`; no column was added.
- What the rate did between them is the arriving row's `amount_base` less the leaving row's, on the transfer's date.

Related: docs/memory/erp/erp-transfer-blank-till-currency.md, docs/memory/erp/erp-money-and-currency.md
