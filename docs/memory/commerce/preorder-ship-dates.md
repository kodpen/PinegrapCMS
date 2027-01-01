---
name: preorder-ship-dates
description: The ship and delivery date of an advance order, when its wait ends before the day (goods came early, pre-order taken off by hand), and how far back the shop's lists look for it
module: preorder, order_completion
---

## Which ship and delivery dates does an advance order get?
- Handling starts on the day the goods are there (`get_ship_date()`, `from`). An address with several days ships from the first and is delivered after the last (`pg_preorder_address_days()`): a tool in stock beside a plant for April ships now and is delivered in April. The right of withdrawal runs from that last day.
- A requested arrival date is checked against the last day too, so a method that cannot bring the goods by then is not offered.
- Before #20527 the dates were those of a product in stock: "Right of withdrawal until … (Ended)" stood on plants not sent yet, and the Shipping Report had them in the past. Orders placed before keep their dates until staff mark them shipped.
- The note "Pre-order, ships from …" of a placed order's line names the product's day of now while the line waits for it (`pg_preorder_line_date_now()`, #23061), as View Order does. Before, the buyer's order page and receipt kept the day it was sold with. A line sent, stocked or older than 365 days keeps its own.
- A set goes by the latest day of the parts it was sold with that are still on pre-order, also when that day is moved earlier (`pg_preorder_line_day_sql()`, #24156).
- The dates kept on the order do not follow a day moved later; the right of withdrawal and the return do (#22883): while a line on pre-order still waits, also after another part of the address left (#23093), `pg_return_delivery_state()` asks `pg_preorder_address_wait()` for the product's day now, so the last day is an estimate from it, and goods that all wait have not left.

## When does a line stop waiting before its day?
- When its product has stock, or when the line was given all of its units (`stock_taken`): goods that came early and were all owed leave the stock at 0, and their addresses are picked at once. A set waits while one of its parts is short. Units refunded before they were sent are not waited for (`pg_order_line_has_rest_sql()`), nor is a line refunded whole (`goods-kept-waiting-hunt.md`).
- When the pre-order is taken off on Edit Product. The product then keeps no day; the lists ask the lines' own (`pg_preorder_out_lately()`, `preorder-out-question-speed.md`).

## How far back do the lists look?
- An order's 90 days count from the line's own day, on orders up to 365 days old (`PG_PREORDER_ORDER_DAYS`): pick waves, the units still to send, goods that come in, a shelf count's and Pack's held units (`pg_preorder_line_recent_sql()`).
- Symptom before: plants bought in January and out in April left the waves, or their goods were sold again.
- The other lines of its address count with it (#24198), by `pg_units_to_send()` and `pg_preorder_line_recent_sql()`. Before, yews in stock beside maples for April were "not known" after 90 days: no shipping e-mail, delivery note or shelf count named them.
- A requested arrival date counts in the same way: [[arrival-date-counts-the-days]].
- A day put off since the sale is followed too: the line keeps the day it was sold with, so its product's day counts as well (`pg_preorder_line_moved_sql()`; PR #22883).
- Left: a product put on pre-order again within a year of the first run brings back that run's lines, where their sending was never recorded. A product whose pre-order was switched off has no day, so the line's own counts.

## What do the legal documents say?
- The product's line carries "Pre-order, ships from …" ("available from" when it is not shipped) (`pg_legal_documents_for_order()`). The delivery paragraph: [[order-legal-preorder-delivery]].

Tests: `tests/garden_centre_spring_hunt_test.php`, `tests/plant_nursery_hunt_test.php`, `tests/preorder_address_wait_test.php`.

Related: docs/memory/commerce/arrival-date-counts-the-days.md, docs/memory/commerce/product-preorder.md, docs/memory/commerce/arrived-goods-waiting-orders.md, docs/memory/commerce/units-to-send.md
