---
name: base-currency-move
description: Plan (owner 2026-12-23): changing the base currency of a shop that has sold asks "wrong all along" or "the shop moves"; the move keeps old orders in their currency and converts balances; steps BC1-BC6
priority: 6
---

## What is asked?
- Owner (2026-12-23): `workflow/decisions-made-product-290.md`. It holds what each answer does and how the move is kept; a step reads it first.
- Until this plan is built, the save only warns that no amount is converted (#18265).

## What holds for every step?
- Read `commerce/currency-form-rules.md`, `commerce/order-charged-currency.md` and `commerce/markets-overview.md` first; a step corrects the lines of those files it makes stale.
- No schema: `orders.charged_currency` and `charged_rate` exist, the job's place is a `config_text` row. A step that finds it needs a column or a table stops and asks the architect.
- No stored total is rewritten. Amounts are integer minor units, converted with `round()`.
- The question, both answers and the job run the same from Edit Currency, the list's quick edit and the API: one function decides, the doors call it.
- Every rule is a pure function with its test, red first; no test needs a database.

## The steps (claim as `[plan:base-currency-move] BC1 — …`)
One after another: each changes `includes/fn/store_currencies.php` or reads what the step before wrote.

- BC1 (S, memory only) The count: every amount stored in the base currency or read as base, in one file under `commerce/`. Three groups: records of the past (orders, refunds, subscriptions and their renewals, invoices, ERP documents, the rate history `currency_rates`), balances (gift cards, store credit), and the catalogue with its settings (prices, shipping, discount and coupon amounts, minimums). Each line says "read in the code" or "tried".
- BC2 (M) after BC1: the question. When the base changes while the shop has orders, gift cards or store credit, the save asks which case it is and refuses without an answer; "wrong all along" saves as today. The API takes the answer as a field. Screen check: Edit Currency with the question, both answers, 1440 and 390 px, dark.
- BC3 (M) after BC2: the move's job for orders: the old base's code and the rate onto orders without a charged currency, the rate of orders charged in a third currency rebased; it goes on where it stopped, refuses a second change of the base until it ends, and writes the rate and its counts to the Site Log.
- BC4 (M) after BC3: balances: gift cards and store credit converted at the same rate, each with a line in its own history.
- BC5 (M) after BC4: whatever else BC1's first group holds (subscriptions, invoices, ERP documents, the rate history), each by the rule the architect writes here once the count is in.
- BC6 (S) after all: close-out, by the architect: the currency files of `commerce/` corrected, this file deleted.

## What is not in it yet?
- The catalogue and its settings (BC1's third group): whether the move converts them is asked of the owner once BC1 has landed; the answer adds a step here or a line to "What is not in it".
- A change of a market's currency (`commerce/market-currency-change.md`) is not touched.

Related: docs/memory/workflow/decisions-made-product-290.md, docs/memory/commerce/currency-form-rules.md, docs/memory/commerce/order-charged-currency.md
