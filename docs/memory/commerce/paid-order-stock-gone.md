---
name: paid-order-stock-gone
description: Stock or an event's last place gone while the shopper pays (#18222): the paid order is placed as submitted, the oversold bell says the places asked and left, a cart page opened meanwhile cuts nothing
module: reservation_spots, stock_sales
---

## What happens to an order whose stock or places went while it was paid?
- It completes as it was submitted, same lines, same total, whichever comes first: the shopper's return, the payment service's message, both at once, or the message days later. It completes once.
- `submit_order()` runs `check_inventory()` and `check_reservations()` on a submit, never on a payment's return (`pg_payment_is_return_mode()`). An event unpublished, ended or switched off meanwhile stops nothing either.
- Stock and places left stop at 0. No refund, no lock, no place held while a payment runs (`workflow/decisions-made-product-292.md`, `-86.md`).
- Before: the return took the line off and sent the shopper back; the service's message then refused the order, whose lines no longer made the kept subtotal. Paid, and no order.

## Which submits are still checked?
- Every one with no payment on the way: the first submit, invoice, cash on delivery, a free order. A line the stock or a date does not cover is cut or removed with its notice.

## What if the shopper opens the cart while paying?
- A cart or checkout page only looked at while the payment is open cuts nothing for stock or places (`pg_cart_checks_wait()`, by `pg_cart_payment_waits()`); a submit checks again. Before, the page took the paid line off and the return and the message both refused the order.

## What does the team read?
- The one `oversold` bell line of the order (`order-oversold-warning.md`), to the same people. For places: "Sold beyond places #<number>", "Event places: 4 asked, there were 3"; an order short of both keeps the stock's title and says both.
- The figures are summed over the dates that were short. A date's first line says what it had, so two lines of 2 on a date with 3 left read 4 asked, 3 (`pg_reservation_spots_short()`).
- `pg_reservation_spots_write()` hands back what the date had, read under the date's lock (`$had`). The bell row keeps it in `order_total` as "products/asked/there were" (`pg_stock_oversold_counts()`); a stock-only line is the plain number it always was.

## What was left?
- The order screen does not say how many places were asked and how many there were: no column keeps it, and staff can delete the bell line. The owner is asked (poll 372).
- A cancel or a refunded return, with event tickets on, gives back every place asked, also those the order never got. Waits for the same answer.

Tests: `tests/paid_order_stock_gone_test.php`. Run on a sandbox with a stand-in Stripe service, not with a real one.

Related: docs/memory/commerce/stock-holds-placing.md, docs/memory/commerce/order-completion-from-payment.md, docs/memory/commerce/reservation-spots-write.md
