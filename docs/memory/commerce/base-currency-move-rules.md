---
name: base-currency-move-rules
description: The base currency move's rules (architect, 2026-12-23): why its door is built last, orders in flight, iyzico refunds, open carts, balances, the rounding of every part, what stays outside
module: store_currencies
---

## Why is the job built before its door?
- Beta sites update from `development`. A question screen that lands first offers "the shop moves" with no work behind it; parts that land one by one behind an open door leave a shop half converted.
- So every part is built with no door: only tests and a function call on a sandbox start the job, and each PR says so under "Not verified". The screen, the quick edit and the API open it in the last step.
- The job's record, its parts and what an order gets are written by the job's own step (#18381: `base-currency-move-job.md`, `base-currency-move-orders.md`, `base-currency-move-parts.md` in `commerce/`).

## What happens to an order completed around the move's moment? (step BC2b)
- An order whose amounts were written before the move's moment and that completes after it gets the old code and the move's rate at its completion, never later from the job.
- Two ways there: a request that began before the change and ends after it; a cart with a payment started that the payment service's message completes before the job reaches it.
- A payment already started is never held, nor a payment service's late message. A new sale waits until the prices are converted: [[base-currency-move-sale-held]].

## What must an iyzico refund never do? (own task, before the door)
- Go out in a currency other than the one the payment was charged in. iyzico's protected currency charges a base order in another currency and the order does not say so; once the move writes the old code on it, the order reads as a market's and its card refund is sent.
- The payment's currency is asked of iyzico before a refund; when it is not the order's amount currency the refund is refused as today (`payment-driver-iyzico.md`). A column for it is asked of the architect first.

## What happens to an open cart?
- No code is written on a cart with no payment started: it is priced again when read.
- Its donation and offer lines keep an amount nobody prices again: the catalogue's part converts them at the move's rate, each once. The same when a cart with a payment started loses its code on the visitor's return.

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

Related: docs/memory/plans/base-currency-move.md, docs/memory/commerce/order-charged-currency.md, docs/memory/erp/erp-base-currency-move.md, docs/memory/commerce/payment-driver-iyzico.md
