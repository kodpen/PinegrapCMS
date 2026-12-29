---
name: bookshop-hunt
description: Bug hunt of a bookshop with the ERP (2026-12-29, #23389): price-bound books, two VAT rates, back orders, a school on account, an evening, ISBN; what was fixed, clean, left
---

## What was walked?
- A German shop, prices with tax, 19 % and 7 %, made-up data, on site, till and ERP, screens at 1440 and 390 px.

## What was fixed?
- A book kept with its 978 number was not found by the ten-digit ISBN printed in an older copy, nor the other way round: search boxes, till, stock scan, count, pasted list (`data/product-code-spelling-search.md`).
- A ten-digit ISBN was left out of the product feeds; it goes out as its 978 number (`product-feeds.md`).
- A book on back order that had not come in yet: the right of withdrawal ended 14 days after a delivery that never was, and the goods counted as gone (`order-withdrawal-deadline.md`).

## How does a bookshop keep a book out of a discount?
- With offers on a product group or on named products ("10% on pens and games", 3 for 2, 5 % for regulars): the book keeps its price on site, till and invoice.
- An order-wide discount ("5 euro off from 60") lowers every line, the book too: such a shop does not use one. One code at a time holds; the next replaces it.
- A gift card is a payment and touches no price.

## What reads clean?
- VAT: book 7 %, book with CD 19 %, shipping shared by the lines; the book alone given back takes its own tax and leaves the shipping.
- Pre-order beside stock: sent in parts, the day put off shows on the order; cancelled, the money owed is the total less what was given back, store credit named apart, the gift card stops, the invoice is offered for a return.
- One book ordered in at the till: sold at stock 0, "Collect later" on the customer's account, 10.00 taken as a receipt, View Order reads "Partially paid".
- A school: a purchase order number, 28 copies of 6 titles on account, two titles late (type 0 for them at "Mark as shipped"), 5 copies back lower the account.
- An author's evening: free seats and paid ones with a book, places of each kind, waiting list, door list; a cancelled seat gives place and book back, a no-show's book stays theirs.
- One second-hand copy sold at the till while it lies in a cart; used books bought for store credit, spent on the next order.
- Search with umlauts and Turkish letters; two editions with one name are told apart by code and by "wal taschenbuch"; a wrong check digit finds nothing.

## What was left?
- A book on back order still reads "Estimated shipping" today: needs a decision, #23406.
- A book sold at the counter on back order, without a pre-order day, counts as handed over; a pre-order waits (`counter-sale-preorder.md`).
- A gift card in the order takes a share of the shipping's VAT, #23376; a unit refunded before the parcel is asked for again, #23110.
- A back order older than 90 days no longer counts as waiting, as everywhere (`PG_PICK_WAITING_DAYS`); its withdrawal date is then the sale's own again.
- Store credit given for used books writes nothing in the ERP; the purchase from a private person is entered there by hand.
- JSON-LD and RSS print a ten-digit ISBN as typed.
- Read only: the purchase that brings the ordered book in, a pre-order put off twice. Not walked: the book club; its gift membership and end are in `monthly-box-year-hunt.md`, another title each month is #20546.

Tests: `tests/isbn_search_test.php`, `tests/product_feeds_test.php`, `tests/back_order_return_window_test.php`.

Related: docs/memory/commerce/school-season-hunt.md, docs/memory/commerce/second-hand-shop-hunt.md, docs/memory/commerce/arrived-goods-waiting-orders.md
