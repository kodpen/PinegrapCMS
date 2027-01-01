---
name: innodb-conversion-marker
description: How pg_innodb_convert_table() remembers a MyISAM-to-InnoDB conversion that died, and why an aborted table survives the next table's conversion
module: innodb
---

## What does the conversion marker hold?
- `data/temp/innodb_convert.json` (`pg_innodb_temp_marker()`): `table`, `started` and `pid` of the conversion now running, plus `earlier`: table => start time of the attempts that died and were never retried.
- `pg_innodb_marker_begin()` writes it before the ALTER and moves any table already in it to `earlier`. `pg_innodb_marker_end()` takes the table out after the ALTER, whichever way it ended, and makes the first `earlier` table the marker's `table` again. When nothing is left the file is removed.
- A table in the marker that is still MyISAM, with no ALTER running on it and a start at least 30 s old, answers `aborted`. The upgrade (`retry` false) leaves it alone; the Database Engine screen (`retry` true) tries it again and shows the marker's `table` as an unfinished attempt.

- A marker whose table is on InnoDB: the server finished after the request had gone. The Database Engine screen reads its statistics and takes it out (`pg_innodb_marker_settle()`, #24170; `table-rebuild-statistics.md`).

## Why `earlier`?
- The 2026.4.8 step goes on to the next table after an `aborted` one. With one entry per file, that table's conversion overwrote the record and then deleted it, so the next pass started the dead table again unattended, and the screen stopped naming it. Fixed in #6085.
- Tests: `tests/innodb_test.php` `test_innodb_marker_keeps_an_earlier_aborted_table`.

## Why is the file read again when an attempt ends?
- `pg_innodb_marker_finish()` reads the file as it is then. Before, the conversion wrote back the copy it read at its start: when two ran at once (the upgrade and the screen, two tabs), the first to end removed the other's record, so a death of the other went unnoticed and the upgrade started it again unattended. Fixed in #13422 (test `test_innodb_marker_finish_keeps_another_conversion`).

## How is a statement still running found?
- `pg_db_running_statement()` (db_maintenance.php) reads `information_schema.PROCESSLIST` and keeps, through `pg_db_running_statement_pick()`, only threads whose `DB` is this connection's database. The list holds every database the user can see (all of them with PROCESS), so before #13422 another site's ALTER on its own `orders`, or a host's nightly CHECK, made a conversion answer `running` and greyed out the Database Engine screen's buttons.
