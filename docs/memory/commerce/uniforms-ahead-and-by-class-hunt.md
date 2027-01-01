---
name: uniforms-ahead-and-by-class-hunt
description: "Bug hunt of a school's uniforms ordered ahead and fetched by class (2027-01-01, #24156): sets on pre-order, pickup in two boxes, orders on account, a merge, two people at once; fixed, clean, left"
module: preorder, units_left, pack_parcels
---

## What was walked?
- On a sandbox, by the shop's own functions, View Order and My Account in a browser (1440 light, 390 dark): a set of two shirts and trousers on pre-order for two different days, beside shirts sold alone; pickup at a school and at a shop; three orders on a school's account; two contacts of one parent merged.

## What was fixed? (#24156)
- A parent cancelled on My Account while staff marked the order shipped: both went through, goods given and money owed back: [[order-save-ship-lock]].
- A set packed in two boxes for a pickup was never offered "Mark as shipped": [[pick-pack-parcels]].
- The day of a set's last part moved earlier: the product said the new day, the order the old one: [[preorder-ship-dates]].
- Goods that came in early for sets gave places of the limit back (#24160): [[preorder-limit-count]].

## What read clean when tried?
- A set with parts of two days names the later one; put off, the order and My Account follow. Goods that come in are given to the oldest orders at their own place, and an order is offered to pick once its last part is there.
- A mixed order fetched in part: 3 socks handed over, the set still named with its day, the pickup place on the page.
- On account: a set given back before the invoice, one invoice for three orders, its return invoice, one transfer for the rest, a set given back after it: balance, credit limit, statement and orders agree to the cent.
- Two contacts merged while a pre-order and an open return wait: the orders follow the contact, the return is refunded, the limit's places come back.
- A size on pre-order that is full is refused in an exchange (read in code).

## What was left?
- Parts of a set fetched at a pickup place cannot be recorded. The buyer's own cancel is closed by then: [[customer-cancel-parcel-closed]].
- A set is sold out while one of its parts has stock but takes no back orders ([[product-bundles-backorder]]): the maker ticks Backorder on that part too.
- `GET /orders/{id}` names no pre-order day of a line, so an assistant that reads an order cannot say when it ships.
- Nothing merges two ERP accounts; an order of a merged guest contact is not the account's.

## What was not tried?
- Thirty orders of a class in one hour and a sibling's order fetched with it, the pickup place changed after the order, store credit and a proof through a merge, the texts of the "order shipped" mail, a card that changes a quantity or a size, a real payment.

Tests: `tests/order_cancel_lock_test.php`, `tests/pack_parcels_test.php`, `tests/units_left_test.php`, `tests/bundle_parts_told_test.php`.

Related: docs/memory/commerce/uniform-maker-hunt.md, docs/memory/commerce/product-preorder-hunt.md, docs/memory/commerce/stock-pickup-hunt.md
