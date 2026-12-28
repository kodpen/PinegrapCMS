---
name: decisions-made-schema-138
description: Decisions made, schema part 138 (2026-12-28): the ERP's "Make" entry: the tables erp_makes and erp_make_items, and the kinds make_out, make_in, make_undo of erp_stock_moves
---

## Where are the rules and the other parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-schema-137.md`.

## How is a make stored? (owner, 2026-12-28, agent channel polls 614 and 617, messages 11502 and 11561, #20547)
- Before: goods made from other goods had no document; their cost was typed under Opening costs.
- Poll 614 named "iki tablo"; poll 617 added the three kinds of the stock ledger and he chose "Şimdi başlasın, yetişirse bu sürüme".
- `erp_makes`: `id` INT UNSIGNED AUTO_INCREMENT, primary key; `make_date` DATE NOT NULL DEFAULT '0000-00-00'; `status` ENUM('done','cancelled') NOT NULL DEFAULT 'done'; `share_by` ENUM('quantity','weight') NOT NULL DEFAULT 'quantity'; `note`, `cancel_reason` VARCHAR(255) NOT NULL DEFAULT ''; `created_by`, `created_at`, `cancelled_by`, `cancelled_at` INT UNSIGNED NOT NULL DEFAULT 0. Key `idx_date (make_date, id)`.
- `erp_make_items`: `id` INT UNSIGNED AUTO_INCREMENT, primary key; `make_id`, `product_id` INT UNSIGNED NOT NULL DEFAULT 0; `direction` ENUM('out','in') NOT NULL DEFAULT 'out'; `product_name` VARCHAR(255) NOT NULL DEFAULT ''; `quantity` DECIMAL(15,4) NOT NULL DEFAULT 0; `cost_total` BIGINT NOT NULL DEFAULT 0; `sort` SMALLINT UNSIGNED NOT NULL DEFAULT 0. Keys `idx_make (make_id, sort)`, `idx_product (product_id)`.
- `erp_stock_moves.kind` gains `make_out`, `make_in` and `make_undo` after its values of today. The table is a released one: appended only, tried with `ALGORITHM=INSTANT`.
- Not approved, as the architect left them out: a `make_id` column on `erp_stock_moves` (the make is found through `line_id`), and `extra_cost`, `extra_booked`, `extra_note` on `erp_makes` (no further cost in the first version).
- Shape: one migration step of the open version with `install_create_table()` and the idempotent ENUM change, in `get_tables()`, the runner's list and `baseline.sql`, run twice. `cost_total` joins the money columns of a base currency move. A running site gets two empty tables and three kinds nothing uses until its first make.

Related: docs/memory/plans/erp-make-entry.md, docs/memory/erp/erp-stock-moves-and-cost.md, docs/memory/release/how-to-add-migration.md
