---
name: order-exchange-hunt
description: Bug hunt of exchange orders and orders sent again (2026-12-28): a return's worth given twice, exchanges that never finished, money owed again after a cancel; what read clean, what was left
module: return_exchange_press
---

## Which walk was hunted?
- An exchange made, paid, changed, cancelled and exchanged again, and an order sent again and then returned: prices, stock, revenue, tax, points, commission, the API and the ERP's open amounts.

## What was fixed? (PR #22439)
- One return's worth was given twice: O exchanged into E1, E1's goods into E2, then E1 cancelled. The first return could be refunded in full while E2 stood paid by the same money. See `order-exchange-press.md`.
- An exchange of goods that cost nothing (a piece of an order sent again) stayed "received" and open for ever: `pg_return_exchange_settled()` asked for an amount above 0.
- After the exchange order was cancelled the buyer read "Money refunded" though nothing went back, and the return stood in no open list and rang no reminder: `pg_return_exchange_owes()`, `order-follow-named.md`.
- An exchange order whose difference was never paid, exchanged once more: its return stayed open with a refund date for the unpaid part. What the buyer never paid is no money left to give back.

## What read clean on the sandbox?
- A dearer, a cheaper and an equal variant; two lines with one exchanged, a 10% discount and shipping, the rest refunded to the cent; a second exchange of the piece left; a sold-out variant and the same product refused.
- A set as the new goods: its parts leave the stock, and a set whose parts are sold out is refused. A made-up set needs `pg_bundle_refresh()` first: the set's stock is kept on its product row.
- Points and the affiliate's commission through an exchange, its cancel and its refund; a first order paid in part by a gift card (the rest goes back to the card first, the payment after the cancel); a buyer without tax.
- Revenue: the first order stays in its month, the exchange order adds the difference in its own.
- A line sent again at 0 and returned at 0; stock out and back with every cancel.
- ERP on, invoices issued: the open amounts of both orders before and after the cancel.

## What was read in the code alone?
- Two staff pressing at once (the return's lock), the marketplace refusal, the tax report's rows, the books connections, the API's moves.

## What was left?
- #22457: an exchange order whose goods came back still asks for its unpaid difference.
- Known limit: which line was exchanged for which goods is stored nowhere (`tax-report-exchanges.md`).
- The API's `GET /returns` with `status=open` reads the stored status: a return owed again after a cancel is under `refunded`, with its refund date.
- Not tried: the mails' and flows' texts. Another market's currency and a return invoice beside a cancelled exchange ran clean later (`shop-walks-left-untried-hunt.md`); the job that cancels unpaid orders: `order-exchange-rest-told.md`.

Related: docs/memory/commerce/order-exchanges-scope.md, docs/memory/commerce/order-exchange-press.md, docs/memory/commerce/clothing-shop-exchanges-hunt.md
