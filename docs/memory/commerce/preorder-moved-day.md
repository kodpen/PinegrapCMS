---
name: preorder-moved-day
description: A pre-order whose day was moved: who writes the new day to the order lines that wait, and which day the Shipping Report, its lists and the API tell of an address that waits
module: preorder, preorder_day_move, preorder_address_day, shipping_report
---

## Which day does an order line carry? (#24264)
- Architect (2027-01-01): the day the seller promised last. When the day of a running pre-order is moved, earlier too, the lines that wait take it (`order_items.preorder_date`). The note stays with the line (owner, `decisions-made-schema-63.md`).
- Symptom before: sold for 20 January, moved to 10 March; once the goods were in the order page named 20 January again. So it did for a line sent early, a product without stock count whose day had come, and a pre-order taken off.
- Not touched: a line sent, given its goods or opened, an order over 365 days old, the kept documents. Taking the pre-order off writes nothing.
- A set's line takes the latest day of its parts still on pre-order.

## Who writes it?
- `pg_preorder_day_save()` (`includes/fn/preorder_day_move.php`) writes the product and the lines in one transaction, both or neither, and says how many lines. Three doors: Edit Product, `POST /products/{id}`, a Workspace change (its Undo too). Bulk edits, list cells, the import and a variant set's change write no day of an existing product; a copy or a new variant has no orders. `tests/preorder_day_move_test.php` fails when another file writes the day.
- Turned off and on again is a second run, not a move: a line whose day is not the product's own before the save is left.

## What does it change in the counts? (accepted, architect 2027-01-01)
- The 90 days of the lists count from the new day: 47 days fewer for 20 March moved to 1 February, 49 more for a moved pre-order taken off.
- The limit: a line sent on 6 March counts until 10 March. First-run lines can hold places of a second run until their day: fewer are sold, never too many (confirmed 1, 2027-01-01).

## Which day is told of an address that waits? (#24265)
- Architect (2027-01-01): the dates on the order are never written. While everything left of an address waits, the later of its ship date and its product's day is told, as the right of withdrawal reads it (`pg_preorder_address_wait()`): a later typed day stands, and so does a later day of the sale after a move to an earlier one.
- `pg_preorder_address_dates()` says it of one address, `pg_preorder_address_moved_sql()` of a list; one test holds both together (`includes/fn/preorder_address_day.php`).
- Shipping Report and the order lists by ship date: units still to send stand under that day, units sent under the stored date. Goods in stock beside the pre-order ship now, so that address keeps its date.
- API, `shipments[]` of an order: `ship_date`, `delivery_date` (same distance to the ship date; with goods that ship now, no earlier than the day) and `dates_estimated: true`, a key only an address that waits has.
- Symptom before: 49 waiting units under "Before" on 1 February.

## What does it cost?
- MariaDB 10.11, 2027-01-01: 10,000 waiting lines written in 0.14 s, 10,000 of a set in 0.4 s, 50,000 in 0.7 and 1.7 s.
- The report: `customer-and-shipping-reports-speed.md`.

Tests: `tests/preorder_day_move_test.php`, `tests/preorder_address_day_test.php`.

Related: docs/memory/commerce/preorder-ship-dates.md, docs/memory/commerce/preorder-limit-count.md, docs/memory/commerce/shipping-report.md
