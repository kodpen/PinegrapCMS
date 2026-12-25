---
name: clean-up-tool-recent-kept
description: What Clean Up never deletes whatever its name: a data/temp entry or data/files file touched in the last day, a folder in data/files, a file a row names in another case (#16241)
module: clean_up_tool
---

## What does the sweep never take, whatever its name?
- A name in `data/temp`, or a file in `data/files`, that anything wrote in the last day (`PG_CLEAN_UP_KEEP_SECONDS`, 86400; `pg_clean_up_touched_since()`, a folder judged by everything in it, a link by itself). Before #16241 a restore extracting into `restore_<id>/`, a backup writing its dump, an import's source, a staged update bundle, a `.tmp` of a whole-file write or an image save went mid-run.
- A folder in `data/files`, and a file a `files` row names in another case (a case-insensitive disk serves it): `pg_clean_up_orphans()`.

## Why a day?
- The parts of an unfinished automatic backup are kept a week (`auto-backup-resume.md`) and the image editor its untouched uploads; a running job keeps touching its files, so a day never takes one, and a cache only waits a day longer.
