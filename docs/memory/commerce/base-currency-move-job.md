---
name: base-currency-move-job
description: The base currency move's job (architect, 2026-12-23): why its door is built last, its record in config_text, orders, balances, the rounding rule of every part, what stays outside
module: store_currencies
---

## Why is the job built before its door?
- Beta sites update from `development`. A question screen that lands first offers "the shop moves" with no work behind it; parts that land one by one behind an open door leave a shop half converted.
- So every part is built with no door: only tests and a function call on a sandbox start the job, and each PR says so under "Not verified". The screen, the quick edit and the API open it in the last step.

## What does the job keep?
- One `config_text` row: the old code, the new code, the rate, the moment of the move, the parts done and the place reached in the part that runs.
- It goes on where it stopped. Until it ends a second change of the base is refused. The rate and each part's counts go to the Site Log.
- One rate for every part: the one the save's rebase uses (`workflow/decisions-made-product-290.md`).

## What happens to orders?
- An order older than the move with no `charged_currency` gets the old code and the rate. An order charged in a third currency has its rate rebased to the new base. No total is rewritten.
- A renewal order made after the move is written in the subscription's currency at the day's rate, never as a copy of the first order's columns; a test pins it once #18265 has landed.

## What happens to balances?
- Gift cards, store credit, unpaid commissions and a repeating commission's amount.
- Each balance is converted exactly once, and cannot be spent between the save and its own conversion.
- Old rows of a card's use history are not converted; the card gets a note. A Givex balance is not ours and is not touched.

## How is an amount rounded, in every part?
- `round()`, never a cut. A row is converted; a sum is built from its rows, never converted itself.
- An amount that is not zero never becomes zero: it becomes the smallest step. A currency without minor units is rounded to its `pg_currency_minor_step()`.
- Order totals are not rewritten, so a report's sum can differ from the converted sum by a few minor units (4 over 504 orders on the sandbox): accepted.
- The ERP's ledger rows are the one exception to the smallest step: `erp/erp-base-currency-move.md`.

## What stays outside the plan?
- A shop that changed its base earlier: nothing says which orders are older, so it cannot be repaired.
- Amounts in the texts of pages and e-mails, and what was already sent to a marketplace.
- A refund or a renewal at a payment service was not tried: the door's PR says so in its body.

Related: docs/memory/plans/base-currency-move.md, docs/memory/commerce/order-charged-currency.md, docs/memory/erp/erp-base-currency-move.md
