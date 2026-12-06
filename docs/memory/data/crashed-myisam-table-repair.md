---
name: crashed-myisam-table-repair
description: A crashed MyISAM/Aria table reads as ENGINE NULL on MySQL 5.7 and MariaDB; how the Database Engine screen tells it apart (TABLE_COMMENT) and offers Check and Repair
module: db_maintenance
---

## Why does a crashed MyISAM table show as "unreadable"?
- MySQL 5.7 and MariaDB cannot open a MyISAM or Aria table marked as crashed (the server was killed during a write) to fill `information_schema.TABLES`: `ENGINE` comes back NULL and `TABLE_COMMENT` holds the error, "… is marked as crashed and should be repaired" or "Incorrect key file for table …; try to repair it".
- `pg_db_table_catalog()` gives such a table engine `''` and keeps the comment as `comment`.

## How is it told apart from another unreadable table?
- `pg_db_table_marked_crashed($row)`: engine `''` and the comment says "marked as crashed" or "try to repair". A missing InnoDB tablespace or any other reason stays plain unreadable.
- `pg_db_table_repairable($row)`: the MyISAM family (`myisam`, `aria`, `mrg_myisam`, `isam`) or a crashed unreadable table. The screen and `pg_db_repair_table()` use it.

## What does the Database Engine screen offer?
- Findings: an unreadable table reads "{table}: the table is marked as crashed and should be repaired" when crashed, else "the server cannot read the table's definition". Every unreadable finding has Check (CHECK TABLE says why); a crashed one has Repair too. The Table health card draws Repair by the same rule. A findings row's buttons wrap inside the row: at 390 px Check and Repair side by side ran 11 px past it.
- `pg_db_repair_table()` sends REPAIR TABLE for an engine `''` table; only a known engine outside the MyISAM family answers `unsupported`. Before (#13715, PR #13733) an empty engine got the InnoDB text and no button was drawn.

## Does the hourly sweep repair it?
- No: `check_and_repair_database_tables()` still reports an empty-engine table as `error` and skips it. Whether it may REPAIR such a table unattended was asked of the architect in the fixing PR; until answered, the repair is the operator's from the screen.

Related: docs/memory/data/table-engines-and-row-size.md, docs/memory/workflow/bug-hunt-areas-database-engine.md
