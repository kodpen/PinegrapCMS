---
name: decisions-made-schema-120
description: Decisions made, schema part 120 (2026-12-25, owner poll 540; architect): table erp_invoice_tax_parts, the last shape of iyzipay_3ds_state.created_at, two comment columns that compare exactly
---

## Where are the rules and the other parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-schema-119.md`.

## Where does an ERP invoice keep an order's named taxes? (owner, 2026-12-25, agent channel poll 540, message 8618)
- Asked for step NT6 of `plans/named-tax-parts.md`: a document holds two taxes at most (`tax_*`, `tax2_*`) and their names are the site's settings; a sale with GST 5 + QST 9.975 printed one line without names. A second tax is refused by Xero, QuickBooks and an e-document, and three names would not fit.
- Owner: "Yeni tablo: belge satırının adlı vergileri". Not chosen: the same table with typed documents now; no schema, names read through the order (a return of an order with two zones gets the wrong mix, a deleted order loses them); the invoice left as it was.
- Architect's shape: `erp_invoice_tax_parts` with `id`, `invoice_id` (indexed), `invoice_item_id` INT UNSIGNED NOT NULL DEFAULT 0 (indexed), `name` VARCHAR(50) in the collation of `order_tax_parts`, `rate` DECIMAL(6,3), `amount` BIGINT in minor units, `position`. Every part has a line: an order's charges stand on the invoice as lines of their own.
- Created in its last shape, in `baseline.sql` too. No column is added and no old document rewritten; a document without rows prints as before. Totals, `tax2_*`, the ledger and what goes to the services stay.
- The shape also fits a document typed by hand, which gets its names after the release with no further schema.

## Which shape has iyzipay_3ds_state.created_at? (architect, 2026-12-25)
- `TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP`, no ON UPDATE; rows with NULL are deleted first. The installer's shape and the migration's had parted (NULL allowed in one). Under the owner's rule of 2026-12-24 that a table stands in one shape at the release.

## Do a Fediverse comment's actor and id compare exactly? (architect, 2026-12-25, under polls 510 and 511)
- `comments.remote_actor` and `comments.remote_id` turn `utf8mb4_bin`: they name one account and one note exactly (`decisions-made-schema-113.md`). Rule only: what is done to one remote account reaches that account's comments alone.
- The open version adds both columns, so the step that creates them is edited and a catch-up step turns them on databases that ran the earlier shape (`release/open-version-creates-last-shape.md`).

Related: docs/memory/workflow/decisions-made-schema-119.md, docs/memory/plans/named-tax-parts.md
