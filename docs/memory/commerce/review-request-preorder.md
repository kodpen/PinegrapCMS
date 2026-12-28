---
name: review-request-preorder
description: The review request e-mail of an order with a pre-ordered product (#23076): held while a line waits for its day, started by the shipment that brings it or by the refund of its last waiting units
module: reviews
---

## Why was the buyer never asked about the pre-ordered product?
- The request goes out once per order and the first shipment started it: the extra in stock was sent, the e-mail left the pre-order out, and nothing asked when it was sent.

## What holds the request now?
- `pg_review_request_start()` starts nothing while a line sold on pre-order waits for its day and has units to send (`pg_review_preorder_units()`), whoever calls it: a shipment or a payment. No campaign row is made, so the shipment that brings the product starts it, about both.
- The day is the product's own now: moved later it holds on, once it passed or the stock came early it holds nothing, and the next shipment asks about every line as for any order.
- Units to send are `pg_units_to_send()`'s, without the parcel numbers of the address: a number says nothing about a line that waits. Sent in part: the rest holds it. Sent in part and the rest refunded: nothing waits, and the product is asked about.
- A place on an event's date holds nothing: its own rule stays. A renewal's rule stays too.

## The parcel comes months after the first one: is it a "parcel sent later"?
- `update_order()` asks for no review of a parcel sent more than 60 days after the goods (`old-order-breaks-hunt.md`). A product without stock tracking gets no 0 written on its line, so its own parcel read as one. `pg_review_preorder_after_parcel()` tells it apart: the line's day lies after the address's first parcel.

## The waiting line is refunded and nothing is sent any more?
- `pg_review_order_refunded()` (refund by lines and refunded return) starts the request once the last pre-ordered units still to send went back and something stays with the buyer. It goes the way of a late payment, `pg_order_state_review_on_payment()`: only when an "Order Shipped" e-mail of the order was made and the order still reads as shipped.
- The whole order cancelled or refunded: no request.

## What is not asked?
- A shop without an enabled "Order Shipped" profile: the refund starts nothing, as nothing says the customer was told.
- The day passes and the product is sent by a door that mails nobody (API without `notify`, ShipWorks): none, as for any order.
- The day is moved later after a shipment already started the request: it goes out without the product, once.

Tests: `tests/review_request_preorder_test.php`, `tests/review_request_left_out_test.php`.

Related: docs/memory/commerce/product-review-request-email.md, docs/memory/commerce/product-preorder.md, docs/memory/commerce/units-to-send.md
