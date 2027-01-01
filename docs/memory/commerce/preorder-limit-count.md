---
name: preorder-limit-count
description: What counts as sold against "How many may be pre-ordered": unpaid and unsent orders, every part of a set even when its goods are in; what gives a place back, when a line was handed over
module: preorder
---

## What counts as sold? (architect, 2026-12-24)
- Placed order lines that keep a pre-order date (`order_items.preorder_date`), and the units inside bundles sold that way; no counter is stored (`pg_preorder_sold()`). Edit Product shows the count and, when bundles are in it, how many are in them and that each holds its place even when its goods are already here.
- A cancelled order, a returned unit and one refunded by lines before sending give their place back; a unit both returned and refunded counts once.
- A line whose own day has passed AND that was sent (or whose access opened) belongs to an earlier pre-order: a date moved later keeps the unsent lines counted, and a second pre-order after everything was sent starts empty.
- Goods that come in free no place, for a line sold alone as for a part of a set: a limit of 100, 30 sets and 30 alone, 40 pieces early, 40 are left (#24160). Symptom before: 70 were left, a run of 100 could sell 130.
- Architect (2027-01-01): every part of a set sold ahead counts, `order_item_components.stock_taken` is not subtracted. Limit of it: nothing stored tells a part that came from the stock at the sale from goods that came in later, so a part taken from the stock holds a place of a pre-order of it started later, until its set was sent and its day has passed. The shop sells fewer, never too many.
- Left as it is: a second pre-order started before the first one's day still counts the sent lines; a line sent after its old day, while the date was moved, stops counting.

- Restore Order asks the same count of its one order (`pg_preorder_restore_needs()`, #24231): units given back before the cancel take no place, a set takes the products it was sold with.

## When does `order_items.access_from` say "handed over"?
- `pg_preorder_line_opened_sql()` answers it, never `IS NOT NULL` alone (PR #20350). An order not paid keeps its place after its day too: the column holds a mark while access or a gift card waits for the payment (`access-opens-when-paid.md`).
- A line with an address whose product gives no access gets the day too when the product is out (`pg_preorder_access_none_close()`): there only sending counts. A counter line leaves once handed over.
- Symptom: a full pre-order moved on after its day showed "Pre-ordered so far: 0" with unpaid orders or unsent parcels, and sold their pieces again.
- Left: a printed book that opens a file leaves the count when the file opened, sent or not.

Tests: `tests/preorder_limit_test.php`, `tests/preorder_address_left_test.php`.

Related: docs/memory/commerce/preorder-limit.md, docs/memory/commerce/arrived-goods-waiting-orders.md
