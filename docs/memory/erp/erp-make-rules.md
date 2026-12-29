---
name: erp-make-rules
description: The rules of a make (goods used, goods made) in includes/erp/makes.php: checking, saving, undoing, reading, what is refused, the lock, how the cost is shared, the events
---

## Which functions does a screen, the API or the assistant call? (#22661)
- `erp_make_check($input)`: `error` (`''` when it can be saved), `field` (`make_date`, `share_by`, `currency`, `out`, `in`, `''`), `product_id`, `make` (`share_by` as it will be, `cost_total`, `uncosted` names, `out` and `in` with `product_name`, `quantity`, `cost_total`, `tracked`). Writes nothing: the preview.
- `erp_make_save($input, $user_id)`: `success`, `error`, `field`, `product_id`, `id`, `short` (rows of `erp_stock_shortage_rows()`, for `erp_stock_shortage_texts()`).
- `erp_make_undo($id, $reason, $user_id)`: `success`, `error`, `short` (made goods already sold, #23187; words with the last argument of `erp_stock_shortage_texts()` true). `erp_make_undo_refusal($make)` without a reason says whether to offer it.
- `erp_make($id)`: the row with `number` ("Make 12"), `currency`, `cost_total`, `out`, `in` (each with `unit_cost`, an exact price); null when there is none. `erp_makes_of_items($ids)`: item id to make id, for stock moves.
- `$input`: `make_date` (Y-m-d, today when empty), `share_by`, `note` (cut at 255), `currency` (only the base one passes), `out` and `in`: lists of `product_id`, `quantity` (typed text or a number). Rows left empty are dropped. The caller checks the ERP right and `erp_make_ready()`.

## What is refused?
- A side without products, more than 200 products, an unknown or binned product, a bundle, a product twice on one side or on both sides.
- A quantity not above 0; parts of a unit and more than the stock for a product that tracks stock. Others may be used in parts and without a count.
- A date after today or up to the books lock, another currency, `weight` when a made product has none, a base currency move under way.
- An undo without a reason, a second undo, a make dated up to the lock. An undo after a sale is allowed: the count stops at 0 and the sold goods keep their cost.

## How much stock is there to use?
- What the default stock location holds (nothing when every location is closed to sale), or the product's count without locations, less committed moves not taken yet. Asked even when "documents change the stock" is off (`erp_stock_documents_on()`); the make then leaves the counts alone.

## How is the cost shared?
- By quantity × weight when every made product has a weight, else by quantity; `share_by` chooses. The shares add up to the moves' sum exactly (`erp_make_shares()`). A product used without a cost counts as 0: `uncosted` is there to warn.

## What keeps two makes from using the same goods?
- The counts change after the commit, so row locks are not enough. `erp_make_alone()` holds a `GET_LOCK` of the database over the whole save or undo, the counts included; after 10 seconds the answer is "try again in a moment".
- Inside, the rows are locked before any plain read: costs by product id, locations, products, `product_stock`. Then all is checked again.
- Neither function is called inside another ERP transaction.
- A checkout can still take goods between the commit and the count: `short` names them.

## What was tried? (MariaDB 10.11, not MySQL)
- Two makes of 7 from 10, both past the first check: one saved, the other refused with 3 left (confirmed 1, 2026-12-28). Two undos at once: one done.
- An opening cost saved while a make commits overwrote the made average (3.00 became 9.99): `erp_openings_costs_save()` now locks every cost row before its first plain read.

## What is announced?
- `erp_event_make($id, $event)` inside the transaction: `erp.make.created`, `erp.make.cancelled`, with `used` and `made`. Both are in the audit log (kind "Make entries", linked to the make). They reach no webhook until `erp_webhook_events()` lists them.
- The bare texts "Make" and "Makes" are the vehicle brand in Turkish; a make's screens use "Make entries" and "Make {var:1}".

Tests: `tests/erp_makes_test.php`. Related: docs/memory/erp/erp-make-ledger.md, docs/memory/erp/erp-make-screens.md
