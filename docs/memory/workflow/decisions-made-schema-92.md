---
name: decisions-made-schema-92
description: Decisions made, schema part 92 (2026-12-23): a saved order report holds the grouping by offer; the form of its columns is part 96
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-schema-91.md`.

## May the open version append "offer" to the levels of a saved order report? (owner, 2026-12-23, agent channel poll 405, message 6486)
- Why asked: `order_reports.summarize_by_1`, `_2` and `_3` are ENUMs. The new level "Offer" of Order Reports (`decisions-made-product-324.md`) could not be stored: Save said it worked, wrote an empty value, and the report opened not grouped.
- Owner (2026-12-23): "Kaydedilebilsin, şema adımıyla".
- How: the three columns become plain text, which holds `offer` and every later level (`decisions-made-schema-96.md`). `visitor_reports` is not touched.
- Not chosen: a ready report "Sales by offer" that cannot be saved; no grouping by offer.

Related: docs/memory/workflow/decisions-made-product-323.md, docs/memory/workflow/decisions-made-product-324.md, docs/memory/workflow/decisions-made-schema-48.md
