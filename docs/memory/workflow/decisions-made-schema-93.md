---
name: decisions-made-schema-93
description: Decisions made, schema part 93 (2026-12-24): order_items gains access_from, the day the access of a line sold on pre-order opened
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-schema-92.md`.

## May an order line keep the day its access opened? (owner, 2026-12-24, agent channel poll 459)
- Why asked: a file bought as a pre-order opened with the order and its days of access ran from then. Opened on the day it is out, the line has to remember that day: the product's date can move, stock can come early, and cancel and refund count the days again later.
- Owner (2026-12-24): "Satırda erişim günü tutulsun".
- Decided: one re-runnable step of 2026.11.0 adds `order_items.access_from` DATE NULL; `baseline.sql` gets it too. As the column is added, pre-order lines already sold take their order's day, so nothing open today closes. Rerun twice on a dev database.
- With it: until the day the receipt, the mail and My Account say "Opens on <date>"; on the day one mail per order with the link and the last day of access.
- Not chosen: an index on the new column; the hourly read goes through the products and the index on `product_id`.

Related: docs/memory/commerce/preorder-file-opens-on-its-day.md, docs/memory/workflow/decisions-made-schema-63.md, docs/memory/workflow/decisions-made-schema-92.md
