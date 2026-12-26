---
name: erp-fine-account-price
description: An account's own price finer than a hundredth (0.085 a word): how the Account prices screen reads, stores and writes it, which readers get the exact price, what the shop does with it
---

## Where is an account's price of 0.085 kept and read?
- In `erp_account_prices.price` (hundredths) and `price_fine` (millionths or 0), always written together; `erp_price_exact($row, 'price')` reads them.

Related: docs/memory/erp/erp-fine-unit-price-model.md, docs/memory/erp/erp-account-prices.md
