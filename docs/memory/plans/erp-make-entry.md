---
name: erp-make-entry
description: Plan (owner 2026-12-28, polls 614 and 617, #20547): a "Make" entry in the ERP without a recipe: goods used leave at their average cost, goods made enter with that sum shared; steps MK1-MK6
---

## What is it for?
- A roaster turns green coffee into bags, a baker flour into bread: until now the made goods' cost was typed under "Opening costs" and the goods used showed as lost at a count (#20547).
- Owner (2026-12-28): `workflow/decisions-made-product-417.md`; schema `decisions-made-schema-138.md`.

## What holds for every step?
- Two tables of its own, `erp_makes` and `erp_make_items`; nothing goes into `erp_invoices`. The number is the id ("Make 12").
- Ledger: the kinds `make_out`, `make_in` and `make_undo` of `erp_stock_moves`, written by `erp_stock_record()` in the make's transaction; `line_id` is the `erp_make_items` row, `invoice_id` stays 0, and a move's make is found through its line.
- Sum: goods used leave at their average, which does not move. The sum of those moves is shared over the goods made with `erp_allocate()`: by weight (quantity x `products.weight`) when every made product has one, else by quantity; "Share by" under Advanced, no typed shares. A make never sets `last_cost`.
- No further cost in the first version: labour and energy stay expenses, packaging that is a product goes in as what went in. Profit and loss gets no row.
- Refused: too little stock and parts of a unit for products that track stock (read again under the lock), a future date, a locked date (`erp_lock_refusal()`, on saving and on undo), another currency than the base one, a base currency move under way, a bundle on either side, the same product on both sides.
- A used product without a cost counts as 0; the form warns and links to Opening costs.
- Undo needs a reason, reverses every move under `make_undo` and gives back only what each move changed (`stock_changed`); sold goods keep the cost they took. A saved make is never edited: undo, then a new entry filled in from the old one.
- The purchase-side helpers of `includes/erp/stock.php` take makes in, and `erp_stock_record()` never asks `erp_stock_purchase_of()` for a make. Opening costs leave out a product with a standing `make_in`. Cost rows are locked first, by ascending product id.
- For a shop without a make every helper answers as before: the tests of today pass untouched.

## Which steps? (claim as `[plan:erp-make-entry] MK1 — …`)
The plan's holder marks lines `free`; a line without the word waits.

- MK1 (M) `free` Schema and ledger: the migration step, the install lists, `includes/fn/base_move_erp.php`, `includes/erp/stock.php`, `erp_openings.php`. Tests hold the tried cases: 10 bought at 4.00, 10 made at 6.00, 5 sold, the make undone gives 4.00; the only make undone leaves no cost; a purchase cancelled beside a make keeps the cost.
- MK2 (M) after MK1: the rules, new `includes/erp/makes.php` (check, save, undo, read), events, audit, the lock.
- MK3 (M) after MK2: the screens `erp_makes.php`, `add_erp_make.php`, `erp_make.php`, opened by "Make" in the Stock toolbar. The form in three groups, "What went in", "What came out" and the result line with each product's cost a unit; one make with both lists and "Undo" as a danger button whose confirmation names the effects. Stock history names the make. Screen and speed check.
- MK4 (S) after MK3: Stock Planning counts makes as a third source in `erp_stock_plan_units()`, so goods used are no dead stock.
- MK5 (M) after MK3: API, MCP and assistant: list, read, create, undo, `erp.make.created` and `erp.make.cancelled`, the new kinds in `erp.stock.moves` (a release note), the guide line.
- MK6 (S) after all, by the architect: the lasting lines to `erp/`, this file deleted.

## What is left out?
- A recipe, a further cost, typed shares, serials and lots, stock locations, an edit of a saved make.

Related: docs/memory/erp/erp-stock-moves-and-cost.md, docs/memory/erp/erp-stock-plan-dead-stock.md, docs/memory/commerce/coffee-roaster-month-hunt.md
