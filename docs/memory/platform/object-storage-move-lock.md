---
name: object-storage-move-lock
description: The object store's move job and orphan sweep run one at a time under the cron_runs lock object_storage_move; a refused move keeps an object a row names (#12705)
module: file_storage
---

## Why is the move job locked?
- The general job is not locked against itself: a tick still sending a large file (multipart, minutes) when the next tick starts read the same local rows from the same cursor and sent the same file under the same key.
- Symptom before #12705: the first tick marked the row 's3' and deleted the local bytes; the second found the file gone, took it for "changed while it was sent" and deleted the object the row now named. The file was lost on both sides.

## How does the lock work?
- `pg_file_move_run()` takes `pg_cron_claim('object_storage_move', 3600)` once a pass is due, reads its state again under the lock, and gives it back with `pg_file_move_release()` after saving the state (a shutdown handler covers an exit). A held lock: the tick does nothing.
- `pg_file_storage_orphan_sweep()` takes the same lock before it stamps the day; held, the day's pass waits for a later tick. Reason: a key it read as unnamed is named again when a tick re-sends a replaced or brought-back file under the same key (`files/<id>/<name>`), and its one-by-one deletes ran after that.
- `pg_file_storage_reconcile_run()` takes it too, every tick; held, the walk waits. Reason: between a move's `UPDATE … storage='s3'` and its `unlink`, the moved file is still on the disk; a reconcile of an overlapping tick read it as a replaced file, set the row local, and the move then deleted the bytes (the object went to the sweep).
- Before the cron_runs lock column (2026.4.8) `pg_cron_claim()` answers true: nothing is locked.

## What does a refused move delete?
- `pg_file_move_undo()`: the object only while no stored row names the key (a count of `files` rows); an unread count keeps it, the daily sweep takes a real orphan.

Tests: `tests/object_storage_move_race_test.php` (its own PHP process with fakes).
