---
name: preorder-not-shipped
description: Which words a running pre-order is told with: "ships from" for a shipped product or a set with a shipped part, "available from" for a file, a course, a ticket or a service
module: preorder
---

## Which sentence does a pre-order carry?
- Architect (2027-01-01): one question, is the product shipped. A shipped product, and a set with a shipped part in it: "Pre-order, ships from <date>". Every other product (a file, a course, a ticket, a service): "Pre-order, available from <date>" (#24168).
- Before, an e-book said "ships from" on its page, in the cart, in the receipt and in both legal documents, beside its own "Opens on <date>".
- In a mixed cart every line carries its own sentence. A limit that is reached keeps "The pre-order is full".

## Who decides, and who words it?
- `pg_preorder_ships_sql()`: "Shippable" on Edit Product; for a set, its own switch or that of one of its products. `pg_preorder_select_sql()` brings it as `preorder_ships`, so a reader of the pre-order columns has it.
- `pg_preorder_text($date, $ships, $units)` is the only place that words it: shop pages, cart, checkout, order page, mails, legal documents, the storefront API's cart messages, the counter sale, View Order, Pack and the picking list.
- A row without `preorder_ships` is refused with an exception (`pg_preorder_ships()`), never guessed. A row rebuilt by hand from a query must carry it on, as the cart widget and the variant chooser do.

## Why is a part's counted stock not asked?
- The picking list counts a part that is not shipped but has counted stock as goods (`pg_pick_pack_goods()`, [[pick-pack-bundles]]). A course sold by the seat has counted stock too, and a set of two courses would have said "ships from".

## What keeps "ships from"?
- A line whose product was deleted since the sale; a delivery note, which is for goods that are sent; the labels "Ships From" on Edit Product and "Pre-order ships from (date)" in the designer; the API's field descriptions.

## Where does View Order get the note of a line with no address?
- From `pg_order_view_preorders($id, true)`, in an order with an address too: `pg_pack_order_view_states()` tells of the addresses' lines only. Before, an e-book ordered with a printed book showed no note on View Order, though the printed order named the day (PR #24193).
- A file that opened names no day on View Order, and its own on the buyer's page, when its product goes on pre-order again (`pg_preorder_line_closed_sql()`, #24231).

Tests: `tests/preorder_not_shipped_test.php`, `tests/order_preorder_notes_test.php`.

Related: docs/memory/commerce/product-preorder.md, docs/memory/commerce/order-legal-preorder-delivery.md, docs/memory/commerce/preorder-file-opens-on-its-day.md
