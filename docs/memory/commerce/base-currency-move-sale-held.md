---
name: base-currency-move-sale-held
description: A base currency move holds every new sale until its `settings` part has ended (BC5c; architect 2026-12-23): what is held and what goes on, the sentence, the stuck move
---

## Why is a new sale held?
- The save writes the new base at once; the job converts the prices later, part by part. Until the catalogue part has ended a product of 24.00 in the old base reads 24.00 in the new one, is sold so and goes so to a marketplace. With a stopped scheduled job that lasts hours.
- The owner had the prices converted at the move's rate (`workflow/decisions-made-product-293.md`); a sale at a figure not yet converted breaks that. Read in code, not tried: no door opens the move yet.

## What is the measure?
- The move's record is open and its part `settings`, which follows `catalogue`, has not ended: the bounds of a form's fee are converted there (architect 2026-12-23). One measure for sales, fees and deposits; no place keeps a rule of its own. While the job has no part `settings` (BC5b) it is `catalogue`.
- What is sent to a list outside keeps its own measure, `catalogue`.

## What is held?
- Add to cart, the order's submit on both checkouts and the express order, an order made through the API or in the panel: every way that takes a price from the catalogue.
- The sentence: "Prices are being updated. Please try again in a few minutes." The API answers 503 with `Retry-After`.
- A price sent to a product feed or another list outside waits too (built by BC5a). A marketplace's price waits until the `erp` part has ended as well: its floor reads the average cost that part converts.
- The payment of a form's fee or a booking's deposit that has not started.
- A cart priced while the sale is held gets no session note of its pricing (`workflow/decisions-made-product-298.md`), so its next reading prices it again (BC5a).

## What is not held?
- An order whose payment has started and a payment service's message: they complete as `base-currency-move-in-flight.md` says.
- The site goes on showing its prices; nothing is hidden.

## What about a fee or a deposit asked before the move?
- A form's fee or a booking's deposit whose payment step was opened before the move has no cart to price again. Before its payment is asked, when the base and the move's moment it was written under are not today's (the measure of `workflow/decisions-made-product-298.md`), it is worked out again from the form's or the service's fee today, never multiplied by the rate.
- An amount kept where no such note fits is told by when it was written against the move's moment; when unsure it is worked out again.
- The typed answers and the chosen day and time stay; the payment step is shown again. A source that is gone (the form deleted, the fee removed, the time taken) makes the step invalid, with its reason.

## How is the time kept short?
- `catalogue` and `settings` run right after `balances`, before `orders` and `erp`.
- The save that starts the move runs the job for up to 15 seconds in the same request, the prices first (`base-currency-move-door.md`), and its screen says before the answer that the shop takes no order until its prices are converted.

## What when the move is stuck?
- Held for more than 15 minutes: an error on System Status and a notification to the shop.
- Edit Currency then offers a button that runs the job's next turn in the request, so a shop whose scheduled job has stopped does not stay closed.

## What did this replace?
- "No pause of the checkout" (architect, 2026-12-23), written for orders in flight before the prices were part of the move. It still holds for a payment already started.

Related: docs/memory/commerce/base-currency-move-rules.md, docs/memory/commerce/base-currency-move-catalogue.md, docs/memory/plans/base-currency-move.md
