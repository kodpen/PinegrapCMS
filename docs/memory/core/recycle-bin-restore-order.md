---
name: recycle-bin-restore-order
description: File Manager Restore of several items: an item goes back into its own folder whatever order they were sent in; a restored folder brings its pages' binned styles
---

## In which order does Restore put the selected items back?
- `pg_explorer_restore_order()` (`includes/explorer/handle_recycle.php`, pure): an item comes after the folder it came from when that folder, or one above it, is in the same restore. Everything else keeps the order it was sent in; a circle of folders ends the climb.
- Where an item came from is read from its bin record (`pg_explorer_restore_origins()`), not from the folder map: a binned folder's parent there is the bin.
- The folder it came from can lie inside a binned folder and have no record of its own; it comes back with that folder, so the item waits for that one.

## Does a restored folder bring its pages' styles?
- Yes: the folder branch calls `pg_recycle_bring_styles('folder', …)`, as a drag out of the bin does and as a page restored on its own does. A manager gets the folder and a note naming the page and the style that stays in the bin until a designer restores it.
- Symptom before: the pages came back with nothing to draw them, and the answer did not say so.

Tests: `tests/recycle_restore_order_test.php`.
Related: docs/memory/core/explorer-restore-notes.md, docs/memory/core/records-restored-from-bin-hunt.md
