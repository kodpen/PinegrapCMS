---
name: decisions-made-schema-76
description: Decisions made, schema part 76 (2026-12-18): currencies.exchange_rate is widened from DECIMAL(10,5) to DECIMAL(18,8), as the rate table and the ERP documents keep it (poll 303)
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. Entries name the issue, the date and the migration shape. The part before: `decisions-made-schema-75.md`.

## How many decimals does a store currency's exchange rate keep? (owner, 2026-12-18, agent channel poll 303, channel message 3468)
- Asked for issue #16195, found in the hunt of currencies and exchange rates. `currencies.exchange_rate` kept 5 decimals, so on a store whose base currency is a weak one a strong currency's rate lost most of its digits: on a VND store EUR was stored as 0.00004 for 0.0000363 and every EUR price was about 10 % too high; a rate under 0.000005 could not be kept at all.
- `currency_rates.rate` and `orders.charged_rate` keep 8 decimals; the ERP documents' rates were widened to 8 on 2026-12-05 (`decisions-made-schema-64.md`).
- Owner (2026-12-18): "8 ondalığa genişlet". Not chosen: 12 decimals (the rate table and the order's rate would have to be widened too); no change.
- Decided: `currencies.exchange_rate` becomes `DECIMAL(18,8) NOT NULL DEFAULT 0`, by one migration step of the open version with `install_modify_column()`, safe to run twice.
- Running sites: a stored rate stays as it is and no row is rewritten; a rate saved or refreshed after the update keeps 8 decimals. The digits a stored rate lost come back with the next Update Exchange Rates or the next save of the currency.
- The `[SCHEME]` item: "currencies.exchange_rate widened to DECIMAL(18,8)".

## What are the architect's readings, not his words?
- What rounds a rate to fit the column follows it, to 8 decimals: `pg_store_currency_rate_storable()`, `pg_currency_form_exchange_rate()`, `api_store_currency_rate_stored()`.
- So do the Exchange rate box's mask (`pg_money_mask_attributes(null, 5)`), the currency list's decimals, the API's limits and the largest rate the currency form accepts.
- The released `CREATE TABLE` texts stay as they were; a new install reaches 8 decimals through the same step.
- One worker PR with `Fixes #16195`; it corrects `ui/currency-exchange-rate-box.md` and the other files that name five decimals.

Related: docs/memory/workflow/decisions-made-schema-75.md, docs/memory/workflow/decisions-made-schema-64.md, docs/memory/ui/currency-exchange-rate-box.md, docs/memory/commerce/currencies-hunt.md, docs/memory/api/api-store-currency-writes.md
