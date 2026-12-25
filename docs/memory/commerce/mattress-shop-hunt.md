---
name: mattress-shop-hunt
description: Bug hunt of a mattress shop with a hundred nights to try (2026-12-25): a long return window from the delivery, orders part paid, delivered and returned, free gifts, delivery days; fixed, clean, left
module: returns
---

## What was walked?
- A shop with a showroom that gives a hundred nights to try: the return window counted from the delivery, a free gift whose reason has gone back, a delivery day against the days the shop is closed, an order part paid, part delivered and part returned, a price that changes between order and delivery.

## What was fixed? (PR #20676)
- A frame returned and refunded before it had left the shop stayed "to send" on the order, in the order list's filters and on the packing screens (`units-to-send.md`).
- A return closed with 0 on an order nobody had paid read "the money went back from the order screen", and the customer read "Money refunded". Staff read "No money was given back: the payment of this order had not arrived.", the customer "Return closed" (`order-return-on-account.md`).

## What was left as an issue?
- #20688: on an order paid in part (a deposit) the return offers nothing, and after Payment Received the whole price of the goods. Cancelling such an order names no amount owed back either.
- #20697: a return of an order whose payment is not recorded has a "Refund due by" date and an overdue bell. A cash on delivery order nobody marked as paid looks the same and is owed its refund, so the date was not simply taken away.
- #20693: the checkout's default terms and the Store template say 14 days whatever period the shop set.

## What was tried on a sandbox and is right?
- The collection fee taken off a refund, a free gift kept (its line comes to 0), and an order with a deposit: ordered, invoiced, received, returned and closed.

## What was only read in the code and is right?
- The return period's first and last day and who pays for sending back (`return_period.php`).
- A card the bank refuses to refund: the return goes back to "received" with the service's own words, and store credit or another way is offered.
- An estimated delivery is the ship date plus three days, and a refund is due 14 days after the goods were sent back: on purpose.

## What does the software not do?
- It has no exchange record (`clothing-shop-exchanges-hunt.md`).

## What was not walked?
- A guarantee claim by somebody without an account, the hotel's three deliveries and invoices, inches and centimetres, a screen reader, reward points over a hundred days, a real card refund.

Tests: `tests/units_to_send_test.php`, `tests/order_list_quick_test.php`, `tests/produce_wholesaler_test.php`.

Related: docs/memory/commerce/order-returns.md, docs/memory/commerce/shop-return-period.md
