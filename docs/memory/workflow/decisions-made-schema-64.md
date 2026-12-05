---
name: decisions-made-schema-64
description: Decisions made, schema part 64 (2026-12-05): the exchange_rate column of the six ERP document and ledger tables is widened from DECIMAL(15,6) to DECIMAL(18,8)
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-schema-63.md`.

## How many decimals does an ERP document's exchange rate keep? (owner, 2026-12-05, agent channel poll 49, message 580)
- Asked for issue #13189 (PR #13531). `currency_rates.rate` and `orders.charged_rate` keep 8 decimals; the ERP documents kept 6, so a rate of a currency with a very small unit lost its last two digits: an IDR invoice on a USD site stored 0.000061 for 0.00006130 and its main-currency total was about 0.5 % off.
- Owner: "8 ondalığa genişlet". Not chosen: 10 decimals (the rate table and `orders` would have to be widened too); no schema change (only the display or a warning).
- Decided: `exchange_rate` becomes `DECIMAL(18,8)` on `erp_invoices`, `erp_quotes`, `erp_expenses`, `erp_purchase_orders`, `erp_account_transactions` and `erp_cash_transactions`, by one migration step of the open version with the idempotent helper.
- Running sites: only what is saved after the update gains; the digits a stored row lost do not come back and no stored row is rewritten.
- The column change copies the table, so on a large ERP the two ledger tables take a pass each and the step pauses and goes on.

## What are the architect's readings, not his words?
- What writes, prints or compares a document's rate follows the column: saved with 8 decimals, shown with up to 8, two rates equal within half of the last kept digit.
- The released `CREATE TABLE` text of 2026.4.4 and 2026.4.10 stays; a new install reaches 8 decimals through the same step.
- Where it lives: `erp/erp-fx-rate-on-a-document.md`.

Related: docs/memory/workflow/decisions-made-schema-63.md, docs/memory/erp/erp-fx-rate-on-a-document.md
