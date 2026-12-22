---
name: recycle-bin-stale-records
description: A bin record whose folder, page or file left the bin another way (Edit Page's Folder field): Empty Recycle Bin, the daily purge and Restore drop the record and leave the row alone (#17400)
---

## How can a row leave the bin and keep its record?
- Edit Page saves the posted Folder into `page_folder` (`pg_page_form_folder_write()`), so a binned page saved there into a live folder leaves the bin with its `recycle_bin` row and its parked `pgbin_<id>_` name. Other moves out (`explorer_move`, the External API, the Workspace) drop the record themselves.

## What do the bin's actions do with such a record?
- `pg_recycle_entry_in_bin($kind, $id, $map)` (`includes/explorer/recycle_names.php`): is the folder, or the folder of the page or file, the bin or below it (`pg_recycle_place_in_bin()`, pure over the folder rows). A row gone, a short link or a style answers true: the delete or restore reports those itself.
- Empty Recycle Bin (`explorer_hard_delete` with `all`), the daily purge (`pg_recycle_purge_if_due()`) and Restore (`pg_explorer_handle_recycle_restore()`) ask it first; a row outside the bin loses only its record.
- Symptom before: emptying the bin, or the purge after the retention days, deleted the live page; Restore moved it back to the folder it was binned from.

## Not done
- Edit Page still lets a binned page be saved into a live folder under its parked name; that screen is outside the bin's files.

Tests: `tests/recycle_bin_restore_hunt_test.php`.
