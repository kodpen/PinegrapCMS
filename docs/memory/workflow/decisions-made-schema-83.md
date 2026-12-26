---
name: decisions-made-schema-83
description: Decisions made, schema part 83 (2026-12-23): order_items.places_taken for the places a line took of an event's date, erp_waybills.ship_to_id for a delivery note an address
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. Entries name the issue, the date and the migration shape. The part before: `decisions-made-schema-82.md`.

## Does an order line keep how many places it took? (owner, 2026-12-23, agent channel poll 372, message 5667)
- Before: when an event's last places went while a shopper paid, the order completed as submitted (`decisions-made-product-292.md`), but only the team's notification held how many places there had been. A cancel or a return then opened every place asked, also those never taken, and the date could be oversold again.
- Owner (2026-12-23): "Sütun eklensin", as he approved `stock_taken` for stock (poll 171). Not chosen: no column, the fault written down as known.
- Decided: `order_items.places_taken INT UNSIGNED NULL`. NULL means not written: a line from before the step, or one that holds no place. No index, no second column, no backfill.
- Written in one place, where `pg_reservation_spots_write()` takes places under the date's lock: the smaller of places left and places asked. A cart and an unfinished order write nothing.
- The column is the places the line has taken in all, those that returns gave back included. A restore after a cancel takes places again and writes what it took plus what returns had already given back.
- A cancel opens the taken places less what returns gave back. A return of n units opens the rise of the smaller of (units returned so far, places taken); a unit that took no place opens none. A NULL line opens every place asked, as before.
- The order screen names both figures where fewer were taken than asked, and the tickets issued (`decisions-made-product-303.md`). How many places to open is one pure function.
- Shape: a step of its own in the open version with `install_add_column()`, `baseline.sql` too, run twice on a development database.

## Is a delivery note written an address when an order ships to several? (owner, 2026-12-23, agent channel poll 381, message 5738)
- Before: one open delivery note an order (`erp_waybills_for_order()`), written to the first recipient with every line.
- Owner (2026-12-23): "Her adrese ayrı irsaliye".
- Decided: `erp_waybills.ship_to_id INT UNSIGNED NOT NULL DEFAULT 0`, the id of the order's `ship_tos` row; 0 is a note not tied to an address. No new index; notes that exist are not touched.
- An address's notes hold only that address's shipped lines; it takes one for each part its goods go in (architect, 2026-12-25, #20475: `erp/erp-waybill-in-parts.md`). A line not shipped is on no note; an order with no shipped line is refused. An open note of the old kind (0) on an order blocks notes by address until it is cancelled.
- The invoice stays one an order: `erp_order_invoice_take_waybill()` writes every open note of the order on it.
- The order's documents card shows a row an address with how many of its lines are on a note. The API takes `ship_to_id`.
- Shape: two steps of work; the first carries the column (a step in the open version with `install_add_column()`, `baseline.sql` too), the writer and the API, the second the documents card and New Delivery Note.

Related: docs/memory/commerce/reservation-spots-write.md, docs/memory/erp/erp-internal-waybill.md, docs/memory/workflow/decisions-made-schema-82.md
