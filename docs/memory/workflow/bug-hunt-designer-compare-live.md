---
name: bug-hunt-designer-compare-live
description: Bug hunt of code area designer-compare-live (2026-11-29): what was read, the three faults fixed (move to the page's top level, doubled ids outlined, a closed window's late answer)
---

## What was read?
- `assets/js/pg_compare_changes.js`, `pg_compare_look.js`, `style_designer_compare.js`, their tests (`tests/designer_compare_changes_test.php`, `designer_compare_look_test.php`) and the opening rows in `style_designer.src.js` (`_sdCompareOpen()`, `_pgCompareTarget()`, `_pgBaselineOf()`), with `designer/designer-compare-*.md`.

## Which faults were fixed?
- An element moved out of its section to the page's top level read "Heading moved into Element" (the root's kind), or "Heading moved into " for a list of top nodes. It now reads "Heading moved to the top level of the page" (code `moved_top`, icon `bi-arrow-return-left`).
- A change on the second element carrying a doubled `_id` outlined the first one: the window looked elements up by the id. It now looks them up by the change's `key` (`id#2` is the second element with that `data-pg-node`, `PgCompareLook.nodeOf()`), and an opened row marks only that name as current.
- Compare closed and opened again before the first window's trees or picture came back could take that answer as the new window's own (each window counted its loads from 0), and show the other page in it. Loads are now numbered across windows.

## What read clean?
- Escaping of every text the window writes as HTML, the handle (keys, side of a row, `aria-valuetext`), `liveTree()` with a `|` in a text, `withBase()`, the side choosers and "Load this revision", focus and Escape over the Publish sheet.
