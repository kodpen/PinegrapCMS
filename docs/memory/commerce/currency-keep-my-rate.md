---
name: currency-keep-my-rate
description: The switch "Keep my rate" on a currency (currencies.keep_rate): what the exchange rate update leaves alone, what the ERP, marketplaces and feeds read then, a new base, code before the column
module: store_currencies, currency_rates
---

## What does "Keep my rate" do?
- Owner (2026-12-24, agent channel poll 438): a currency gets a switch that keeps its rate. While it is on, Update Exchange Rates (the button, the scheduled job, the API, an assistant's card) neither asks the feeds for that currency nor writes it; the bound of a factor of two (`rate-jumps-overnight-hunt.md`) is not asked either.
- The base currency has no switch: its rate is always 1.

## Which rate do the ERP, the marketplaces and the supplier feeds use then?
- The kept one: shop and ERP keep one rate. The dated history (`currency_rates`) holds it as source `store`.
