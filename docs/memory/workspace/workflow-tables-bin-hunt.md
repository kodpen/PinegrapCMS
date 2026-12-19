---
name: workflow-tables-bin-hunt
description: The first bug hunt of the workflow table bin (wtable_bin.php): restore tags from the cells, keeps the canvas mark, the API delete for good finds old entries; what read clean and what is left open
---

## What did the hunt fix?
- A restored row was tagged from the bin's stored `links`. A contact merge or a privacy erasure while the row sat in the bin re-points or empties its cells but not `links`, so the row came back tagged to the merged-away or erased contact and missed the surviving contact's history. Now `ws_wtable_bin_restore_refs()` takes the tags from the cells under today's columns, as a row write does.
- A restore dropped `via_message_id`: the row lost "Last written through …" on the table screen. It is written back now.
- `POST /workspace/tables/{id}/deleted-rows/{bin_id}` (delete for good) looked its entry up in `ws_wtable_bin_rows()`, which holds the newest 200: an older entry answered 404. It reads the entry itself through `ws_wtable_bin_row_view()`.

## What read clean?
- Two restores at once: the bin entry is claimed first (`ws_wtable_row_bin_drop()`), the second gets 404; a failed row write puts the entry back.
- A key value taken meanwhile is refused under the key lock; a retyped column retypes the bin's cells too (`wtable_retype.php`).
- Restore, list and delete for good need write access: a view share or a site member is refused (404). A binned table's rows are out of reach (`ws_wtable()` gives no binned table).
- `ws_wtable_bin_days()` treats 0 or unset as 30, the same rule as the panel Recycle Bin (`pg_recycle_retention_days()`); days are counted in seconds, no time zone.
- The purge: 200 rows and 5 tables a run, oldest first; a purged table empties its row bin (`ws_wtable_delete_final()`). No column type holds files.
- Table restore: owner or channel manager, at the table limit; names need not be unique. A table whose channel is gone counts as its maker's own (`ws_wtable_own_sql()`), so it is listed once.

## What is left open?
- The "Deleted rows" card and `GET …/deleted-rows` show the newest 200 with no word of more; the card's count says 200. An older entry can be restored only once newer ones leave. Needs a screen step (a count and a line), not done here.
- A restored row keeps cell values of columns removed since in its stored cells; nothing reads them.
