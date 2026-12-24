---
name: decisions-made-schema-99
description: Decisions made, schema part 99 (2026-12-24): the buyer's order note (orders.notes) and where it shows, a saved order report's levels as plain text, a stock location for damaged goods
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-schema-98.md`, with the other steps of the same schema PR (#19643).

## May the open version add a column for the buyer's order note? (owner, 2026-12-24, agent channel poll 464)
- Why asked: the checkout's note was stored only where `orders.notes` exists, and nothing created the column, so a buyer's note was lost without a word.
- Owner (2026-12-24): "Sütun eklensin, not görünsün".
- What the owner read with it: the note shows on View Order, in print and on the packing slip, in the order e-mail to the shop, in the export and in the API; it is part of the personal data export and of the erasure; plain text, at most 1,000 characters. The shipped templates' checkout does not change: a site adds the field in the designer.
- Architect's settlement, not the owner's word: `orders.notes TEXT NULL`; cut at 1,000 letters, not bytes, tags stripped, line breaks kept, every reader escapes; an empty note draws nothing. The API takes and returns `notes` with the same limit, and a webhook's order body carries it.
- The step and the erasure come first (#19643); the readers and the limit are a PR of their own after it, which also takes the column probes out.

## May the levels of a saved order report become plain text? (owner, 2026-12-24, agent channel poll 465)
- Why asked: `order_reports.summarize_by_1` to `_3` and `order_report_filters.field` were ENUMs, which store a value outside their list as an empty one, so each new level (`offer`, `payment_driver`) needed a schema step.
- Owner (2026-12-24): "Düz metne çevrilsin".
- Approved with it: the four columns become `VARCHAR(32) NOT NULL DEFAULT ''` once; saved reports stay as they are.
- Architect's settlement, not the owner's word: the step reads the column's type first. From then on the one list of levels in the code is the only gate: a save refuses a level outside it with a sentence and never stores an empty one.
- A new level therefore needs no schema step.

## May the open version add columns for damaged goods? (owner, 2026-12-24, agent channel poll 454)
- Owner (2026-12-24): "Ayrıca hasarlı ürün konumu".
- The step, not the owner's word: `stock_locations.closed_to_sale TINYINT(3) UNSIGNED NOT NULL DEFAULT 0` (units there are not for sale); `order_return_items.fit_quantity INT(10) UNSIGNED NULL` (units of the line found fit for sale when the goods came back, NULL = nobody has said) and `fit_location_id INT(10) UNSIGNED NOT NULL DEFAULT 0` (the location that took them).
- No column for the units not fit: they are the line's quantity less `fit_quantity`, and `stock_moves` holds their location and reason. No setting, and no old row is filled.

Related: docs/memory/workflow/decisions-made-schema-98.md, docs/memory/workflow/decisions-made-schema-92.md, docs/memory/release/columns-ahead-orders-comments.md
