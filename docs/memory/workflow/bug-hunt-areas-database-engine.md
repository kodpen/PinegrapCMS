---
name: bug-hunt-areas-database-engine
description: The bug hunt of the Database Engine screen's helpers (table catalog, server facts, OPTIMIZE / CHECK / REPAIR TABLE, findings, InnoDB conversion and marker): what it fixed, opened and read clean
module: db_maintenance, innodb
---

## Which area was hunted?
- `includes/fn/db_maintenance.php` and `includes/fn/innodb.php`, read against `database_engine.php` and the System Status Storage Engine line. No earlier hunt had read them.

## What did the hunt fix? (#13714)
- A failed OPTIMIZE, CHECK or REPAIR TABLE answered only by a status row ("Operation failed", "Invalid argument", "Operation need committed state", "Unknown - internal error") or by the note "The storage engine for the table doesn't support repair" (MERGE, MEMORY) read as done: the screen said "repaired", "optimized" or "no problems found". Now `pg_db_admin_message_failed()` decides; InnoDB's "recreate + analyze" note, OK and "Table is already up to date" stay success.
- The hourly check's report is up to an hour old: a table dropped since stayed a danger finding ("the last check could not run on the table") with no button. `pg_db_table_findings()` leaves out a table the catalog no longer has; an empty catalog (unreadable) keeps every entry.
- A table whose engine information_schema answers as NULL was counted as "still on MyISAM" on the screen and the Storage Engine line, with a Convert button. `pg_innodb_pending_from_status()` leaves it out; it stays the "unreadable" finding.
- Tests: `tests/db_maintenance_test.php`, `tests/innodb_test.php`.

## What was opened as an issue?
- #13715: on MySQL 5.7 and MariaDB a crashed MyISAM table has ENGINE NULL, so it shows as unreadable, the hourly check never repairs it, the screen draws no Repair and `pg_db_repair_table()` refuses it with the InnoDB text. The fix spans `database_engine.php` and `system_status.php` and asks whether the sweep repairs unattended.

## What was left, and why?
- The OPTIMIZE marker (`data/temp/db_optimize.json`) is one file: two OPTIMIZEs on different tables from two tabs overwrite and remove each other's record. It only feeds one "did not finish" notice, so it was not worth a change.
- `pg_innodb_table_status()` reads through `db_items()`, which ends the request (throws in the upgrade) on a failed query, against the file's "no db() here" rule. information_schema.TABLES reads do not fail in practice.
- An InnoDB table created while `innodb_file_per_table` was off still lives in the shared tablespace and reports its free space as its own, so it can be proposed for OPTIMIZE when the setting is on now. Telling it apart needs the tablespace name per table.

## What was read clean?
- Catalog, free-space and OPTIMIZE thresholds (`pg_db_table_file_bytes()`), server version and support check, server facts fallbacks, process-list matching, lock-wait bound and restore, CHECK / REPAIR states, findings order, row-size estimate (fixed sizes, DECIMAL, ENUM/SET, BIT, the three server rules), conversion order of checks, marker begin/end/finish, size label and state texts.
