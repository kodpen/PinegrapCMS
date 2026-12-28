---
name: order-returns-after-a-repair
description: A return of an old order: a repaired piece sent back and returned again (Goods went back to the customer), the return period after a later parcel, the address its e-mails use, an issued gift card
module: returns, shipment_later, order_mail_address, product_form_pieces
---

## How do staff say that a repaired piece went back to the customer?
- "Close the Return" of a received return asks "Did the goods go back to the customer?", with no answer chosen (not of tickets sent to no address: `order-returns-without-delivery.md`). No: closed, the goods stay held. Yes: the status `given_back` ("Goods went back to the customer"), an end; the lines can be returned again.
- A return closed earlier with the goods received and no refund has the button "The Goods Went Back to the Customer". `pg_return_can_give_back()` is the rule, checked again in `pg_return_move()`.
- Architect (2026-12-24): a status, no column; `order_returns.status` is text checked in code. It stamps `closed_at`. My Account shows it as "Return closed" (`pg_return_present()`), so no layout meets a new code.
- API: `action` `give_back`; `close` keeps its meaning and holds the goods. An older client reads a status it does not know: `status` is a string, `status_label` is its text.
- "Record a Return" names the closed returns that may be in the way (`pg_return_kept_hint()`).

## Which day does the return period count from after a later parcel?
- From the time the address was announced as delivered (`order-sent-in-parts.md`). Without that time, from the sale's own parcels: `pg_shipment_later_sale()` leaves out every parcel behind the first gap of more than `PG_SHIPMENT_LATER_DAYS`. The day the sale's last parcel left replaces `ship_date`; `delivery_date` counts only while it is before the later parcel. My Account's right of withdrawal date reads the same state.
- `pg_shipment_later_ids()` names the newest shipment alone, for its arrival: with two repairs it is not the list to leave out.
- Left: goods sent without a number and then a repair with one (nothing tells the parcel from the sale's), and a part of the order sent more than 60 days after the first, which is taken for a later one. Staff record such a return.

## Which address do the e-mails go to?
- `pg_order_mail_address($order_id)`: the contact's, else the order's. The return e-mails, the cancellation e-mail and the store credit e-mail of a cancelled order ask it; View Return and Record a Return name it.
- The contact's while the contact belongs to the order's own customer (`pg_order_mail_address_follows()`); the order's own when a marketplace sold it (a relay made for that order).
- The other mails of an order, and those that keep an address of their own: `order-mails-contact-address.md`.

## When is a line a gift card?
- While its product is one, and for good once it issued a card (`gift_cards.order_item_id`): a deleted product does not make it returnable.

## What does a placed order show of a product's form?
- What was answered (`pg_product_form_order_pieces()`), in My Account, on the receipt page and in its plain text: with the form switched off, with the product deleted (then titled with the stored field name). A form switched on after the sale shows nothing.

Tests: `tests/returns_given_back_test.php`, `tests/order_mail_address_test.php`, `tests/shipment_later_test.php`, `tests/product_form_pieces_test.php`.

Related: docs/memory/commerce/order-returns.md, docs/memory/commerce/old-order-breaks-hunt.md, docs/memory/core/email-address-moved.md
