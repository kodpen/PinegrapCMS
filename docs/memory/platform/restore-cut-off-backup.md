---
name: restore-cut-off-backup
description: The install-screen restore refuses a cut-off sql.sql before the site is touched, asks before a dump of unknown end drops tables, and opens without the user table (#21028, PR #21036)
module: backup_restore
---

## How is a cut dump told from a whole one?
- A new dump announces a closing line with its table count: `restore-closing-line-and-floor.md`. The rest of this part is for older dumps and other programs.
- Every release writes its dumps with `mysqldump.php`: first line `-- mysqldump-php …`, last line `-- Dump completed on: …` (read in 2026.4.4, 2026.4.7, 2026.4.10 and the 2021 starter dump). Never switch its comments off (`skip-comments`): the refusal rests on them.
- `cut`: a statement open at the end of the file, a syntax error in the last statement (cut inside a text behind a semicolon), or the own heading without the last line. Refused; the loaded tables go, the site stays.
- `whole`: the last line is there, also mysqldump's own. Not asked about.
- `unknown`: no last line and nothing open (another program, `--skip-comments`, mysqldump cut between two statements). Asked.
- An older update's backup joins one dump a table and ends with a part without tables; ending with a table's part it is `unknown`.
- `pg_restore_dump_cut()` reads the two ends of the file only: the backup list shows such a folder disabled with the reason. A ZIP's dump is judged once extracted, before it is loaded.

## What does the question show?
- `pg_restore_report()` runs in phase `loaded`, before the swap; `pg_install_ui_restore_question()` draws it. The loaded tables wait beside the site; "Stop and keep the site" drops them (`restore_discard`).
- Tables the site has and the backup lacks, those with rows named and counted (up to 100,000), the last table's rows on both sides.
- Tables that versions after the backup's create (`pg_restore_newer_tables()` reads the migration files) are named apart, as expected.
- "Restore it anyway" posts `restore_accept` with that restore's id, so it holds for that restore only.
- Then `pg_restore_fill_missing()` makes the missing tables of the backup's own version, empty, from the site's: no upgrade creates them and every page would answer "Query failed".
- An empty database is not asked, unless the backup's list shows a fault: a warning step says the end could not be checked.

## Are half-copied files/ and layouts/ noticed?
- Yes, when a file the backup's `files` table (or a page with `layout_modified`) names is on the site but not in the backup's folder: the same question, also for a whole dump. Without the folder at all the site's files are kept.
- A file cut short, or one the site does not have either, is noticed by the backup's own list (`backup-file-list.md`); an older backup has none and is not checked. A ZIP has checksums for each.

## What if `user` or `page` is missing?
- A backup without one of the eleven core tables is refused before the swap (`pg_restore_core_error()`).
- A database that already lost `user`: nobody can sign in, so the lock asks for DB_USERNAME and DB_PASSWORD of `data/config.php` (`pg_restore_owner_proved()`), counted by the same attempt limits. An empty database password never opens it.
- Without `config` or `log` the screen opens too.

## Why?
- A cut sql.sql ended in "The installation is complete" and the swap dropped the site's own tables behind the cut; without `user` no other backup could be chosen. 2026.4.10 has the same code.
- Tests: `tests/restore_cut_off_test.php`.

Related: docs/memory/platform/restore-newer-version-refused.md, docs/memory/platform/restore-files-placement.md, docs/memory/platform/restore-closing-line-and-floor.md
