---
name: recycle-bin-stale-records
description: A bin record whose folder, page or file left the bin another way: Empty Recycle Bin, the daily purge and Restore drop the record and leave the row alone (#17400)
---

## How can a row leave the bin and keep its record?
- Edit Page once saved a binned page into a live folder with its `recycle_bin` row and its parked `pgbin_<id>_` name; it refuses that since #17444 (`ui/binned-folder-kept-on-edit.md`), but records from before may remain. Other moves out (`explorer_move`, the External API, the Workspace) drop the record themselves.

## What do the bin's actions do with such a record?
- `pg_recycle_entry_in_bin($kind, $id, $map)` (`includes/explorer/recycle_names.php`): is the folder, or the folder of the page or file, the bin or below it (`pg_recycle_place_in_bin()`, pure over the folder rows). A row gone, a short link or a style answers true: the delete or restore reports those itself.
- Empty Recycle Bin (`explorer_hard_delete` with `all`), the daily purge (`pg_recycle_purge_if_due()`) and Restore (`pg_explorer_handle_recycle_restore()`) ask it first; a row outside the bin loses only its record.
- Symptom before: emptying the bin, or the purge after the retention days, deleted the live page; Restore moved it back to the folder it was binned from.

## What does Delete permanently say about items that are gone? (#18757)
- `pg_recycle_hard_delete_item()` answers `gone` for an item with no row (its bin record is cleared); `pg_explorer_handle_hard_delete()` counts those apart from `deleted` and adds "2 of the selected rows were no longer in this list…". Nothing deleted is an error. Empty Recycle Bin picks no rows: it only leaves them out of the number.
- A picked file or page restored in another tab is gone from the bin too: it is counted so and stays. Before, the stale tab deleted the live file or page and said so as a success.
- A folder outside the bin is counted and kept the same way (#18789, `pg_explorer_lies_in_bin()`; `ui/explorer-bin-tree-delete.md`). A picked row that no longer exists is told before the delete runs; its bin record goes when the bin is listed again (`pg_recycle_drop_orphans()`).

Tests: `tests/recycle_bin_restore_hunt_test.php`, `tests/explorer_bin_gone_test.php`.
