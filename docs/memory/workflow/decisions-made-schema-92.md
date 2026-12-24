---
name: decisions-made-schema-92
description: Decisions made, schema part 92 (2026-12-23): the three level columns of order_reports gain the value offer, so a saved order report holds the grouping by offer
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-schema-91.md`.

## May the open version append "offer" to the levels of a saved order report? (owner, 2026-12-23, agent channel poll 405, message 6486)
- Why asked: `order_reports.summarize_by_1`, `_2` and `_3` are ENUMs. The new level "Offer" of Order Reports (`decisions-made-product-324.md`) could not be stored: Save said it worked, wrote an empty value, and the report opened not grouped.
- Owner (2026-12-23): "Kaydedilebilsin, şema adımıyla".
- Decided: one re-runnable step of 2026.11.0 appends `offer` at the end of each of the three ENUMs, in the shape of `decisions-made-schema-48.md`: the type is read, the MODIFY runs only while the value is missing, with the full list and the column's NULL rule and default repeated. `baseline.sql` gets the value too. Rerun twice on a dev database.
- Appending rebuilds no table and changes no stored report. `visitor_reports` is not touched.
- Its place: after the schema steps of #18956 and #19003 (`workflow/schema-step-prs-one-at-a-time.md`).
- Not chosen: a ready report "Sales by offer" that cannot be saved; no grouping by offer.

Related: docs/memory/workflow/decisions-made-product-323.md, docs/memory/workflow/decisions-made-product-324.md, docs/memory/workflow/decisions-made-schema-48.md
