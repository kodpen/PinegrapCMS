---
name: bug-hunt-areas-table-where
description: Bug hunt of the conditions over a workflow table's rows (wtable_where.php, 2026-12-05, PR #13682): what was fixed, what read clean, what was left
---

## Which area and files?
- The conditions, sorting and totals over a workflow table's rows: `includes/workspace/wtable_where.php` and `tests/workspace_wtable_where_test.php` (`workspace/workflow-tables-conditions.md`), with its callers read: the query bar and API (`wtable_query.php`), the flow boxes (`flow_rows_get.php`, the canvas's condition fields), rollups.
- Hunted in PR #13682 `[iş] Bug hunt: Workspace table conditions`.

## What was fixed?
- A figure in exponent form (`1.0E-5`, `1e3`), as PHP writes a small or large float (a formula's value handed on by a flow, a JSON number through the API or the page bridge), was refused or held for no row, though a number cell takes it. It is a number now; money stays whole minor units.
- A date written with a T or with seconds (`2026-11-09T10:30:00`), as the flows' own date reader takes it and a webhook may give it, was refused, or in a flow held for no row. It is that minute now; a zone (`Z`) is still no date.
- `where={}` was read as no condition and gave every row; it is refused as no list now, as is `[]` in a condition's place.

## What read clean?
- Each comparison per type, empty cells, "is not" on an empty cell, text folding (İ/ı), status keys, checkbox 1/0, list items, the coarser-day date rule, all/any, stable sort with empty cells last, totals and money's rounded average, the JSON escaping of run values into a box's conditions, the canvas's checkbox default.

## What was left?
- A record link is compared by its number alone: in a column of several kinds, `order:5` also matches `product:5` (as `workflow-tables-conditions.md` states it); changing that is a behaviour question, not taken up.
