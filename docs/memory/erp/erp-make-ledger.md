---
name: erp-make-ledger
description: A make (goods in, other goods out, no recipe) in the stock ledger: tables erp_makes, erp_make_items, kinds make_out, make_in, make_undo, the average cost, undoing, Opening costs
module: stock_cost
---

## What is a make in the ledger? (#20547, #22497)
- Goods leave the stock at their average cost and the sum is shared over the goods that came out, which enter the stock with that cost. No recipe is kept.
- `erp_makes` is the entry, `erp_make_items` a row for each product: `direction` `out` left the stock and went into the make, `in` came out of it. `cost_total` is in the base currency's minor units.
- `erp_stock_moves.kind` has `make_out`, `make_in` and `make_undo` (11.0.452); `line_id` is the `erp_make_items` row, `invoice_id` stays 0.
- Makes are written by `includes/erp/makes.php` alone (`erp-make-rules.md`), its screens in `erp-make-screens.md`.

## How is a move of a make written?
- With `erp_stock_record()` in the caller's transaction, the counts with `erp_stock_apply_pending()` after the commit, as a document's are.
- `make_out`: `cost_total` null, it leaves at the average. `make_in`: its share of the sum of the `make_out` moves. `make_undo`: the other direction, the move's own cost, `reverses_id` its id.
- Whether a make's move changes the average comes from its kind (`erp_stock_moves_average()`); the caller's `purchase_side` is not read.

## What does a make do to the average cost?
- `make_out` and its undoing act as a sale and its cancellation: the average stays, the goods come back at the cost they left with, and the roundings run on with those of sales (`erp_stock_sale_cost()`).
- `make_in` and its undoing act as a purchase and its cancellation, among every helper that asks what stands: 10 bought at 4.00, 10 made at 6.00, 5 sold, the make undone: 4.00. The only make undone leaves no cost row. Goods sold since keep the cost they took.
- A make never writes `last_cost`, `last_cost_date` or `last_move_id`: it is no purchase price.
- An item of a make and an invoice line can have the same number: a make is known by the id of its move, never by `line_id` (`erp_stock_own_sql()`). A new query that joins `erp_invoice_items` on `line_id` names the kinds it means.

## Does undoing give the count back?
- Never more than the move changed (`erp_stock_undone_counts()`, `erp-stock-undo.md`): 4 used from a count of 0 give 0 back.

## What does Opening costs do with a made product?
- It is not listed and a cost typed for it is not saved while a `make_in` stands (`erp_openings_made_sql()`), though its `last_move_id` is 0. It is listed again after the undoing.
- Limit, the same as a purchase's: a typed cost equal to the make's unit cost goes with the undoing (`erp-purchase-undone-cost.md`).

## Where is a make's move seen today?
- Stock and cost, Stock moves: "Make 12" as the document, a link; `make_id` in the API. Stock history: "Used in a make: Make 12", a link for who may open the ERP (`pg_stock_move_refs()`). Profit reads sales alone and leaves makes out. Stock Planning counts the goods used as units gone (`erp-stock-plan-makes.md`).

## Is a shop without a make unchanged?
- Yes: 40 random shops (689 purchases, sales, returns and cancellations) left the same costs, counts and moves on MariaDB 10.11 before and after (confirmed 1, 2026-12-28).
- The three kinds are added to 20,000 rows with `ALGORITHM=INSTANT` on MariaDB 10.11; MySQL was not tried.

## What is left out of a make?
- A recipe, a further cost (labour, energy), typed shares, serials and lots, stock locations, an edit of a saved make (`workflow/decisions-made-product-417.md`).

Tests: `tests/erp_make_ledger_test.php`. Related: docs/memory/erp/erp-stock-moves-and-cost.md
