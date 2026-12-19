---
name: data-site-list-no-open-column
description: data_rows.php list with View open and no column open answers no rows, not one empty object per row: the row count of a table with no open column is closed data
---

## What does list answer when View is open and no column is?
- Architect (2026-12-19, agent channel message 3842): no rows. `rows` is empty and `next` is null; the request is not refused.
- Before, `list` answered one empty object for every row (`[{}, {}, …]`): the visitor saw no cell but learnt how many rows the table holds.

## Why no rows?
- Owner (2026-12-17): a table is closed until opened (`workflow/decisions-made-product-246.md`). With no column open nothing of the table is open, and its row count is data of the table too.

## Why not a refusal?
- The visitor does not make this state. The site's manager does, or it comes by itself when the chosen columns are deleted or retyped. `start` already says `may.view` and an empty `columns`, so the page's script shows an empty table and no error, and no new refusal code is needed.

## What stays as it is?
- `mine`: a person's own rows; their count is not closed to them, and update and delete stand on those rows.
- The order of checks: a condition, a sort or a join that names a closed column is refused as before, and the empty answer comes after it, so the shape of a request does not tell whether rows exist.
- The limit by address counts this request as any other read.

## Where does it stand?
- Not in the code on 2026-12-19; given out as one fix. Its PR corrects the `list` line of `data-site-rows.md`, says what the Data widget draws in this state, and removes this section.

Related: docs/memory/workspace/data-site-rows.md, docs/memory/workspace/data-site-access.md, docs/memory/workspace/data-view.md, docs/memory/workflow/decisions-made-product-246.md
