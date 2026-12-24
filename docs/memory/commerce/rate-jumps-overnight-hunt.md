---
name: rate-jumps-overnight-hunt
description: Bug hunt of a night in which the exchange rate jumps (2026-12-24): the rates job, a rate set by hand, open carts, orders and the ERP; what was fixed, what read clean, what is left
module: currency_rates, store_currencies
---

## Which rate does each place use when the rate jumps overnight?
- What is shown in a currency the shop does not charge in is today's store rate (`currencies.exchange_rate`). What is charged in another currency keeps the rate of its own day (`orders.charged_rate`), and an ERP document the rate of its date (`currency_rates`).
