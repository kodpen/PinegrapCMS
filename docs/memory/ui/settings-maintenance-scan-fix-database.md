---
name: settings-maintenance-scan-fix-database
description: Maintenance scan Database Health fix checks and repairs only the tables found broken; the Tools row's table scan reads every table and its confirm says writes wait on MyISAM/Aria (#16600)
module: maintenance_scan_fix
---

## Which tables does the Database Health fix touch?
- Only those the report marks broken (`error`, or `check_failed`): `pg_maintenance_database_fix_tables()`. A healthy or repaired table is never in the list. Each gets the full CHECK TABLE and, on the MyISAM family, one REPAIR TABLE.
- The report is the one the line rests on, `data/temp/db_health_cache.json` read whatever its age (`pg_maintenance_database_cached_report()`). With no report the light sweep (`check_and_repair_database_tables()`) runs first and marks them.
- The narrowed run is `check_and_repair_database_tables(true, $tables)`: it updates those tables' states in the cached report and keeps the rest.
- An empty list answers "No table was found broken." and counts as fixed.
- Architect (2026-12-19, agent channel message 3917): the Database Health fix heavy-checks and repairs only the tables the check found broken; a healthy table is never locked by the fix, a broken one is locked while it is repaired. MyISAM tables the API writes are never skipped, or a broken one would stay unrepaired.

## Why?
- CHECK TABLE on a MyISAM or Aria table holds every write to it for the whole read. The fix used to run `check_and_repair_database_tables(true)` over every table, so with `api_request_log` on MyISAM every Site API call waited for the check (5.7 s each with 8 million rows; issue #16600). InnoDB tables do not hold writes during CHECK.

## And the Tools row's table scan?
- Unchanged: Database table scan (`pg_maintenance_job_database_deep()`, also the System Status widget's button) reads every table, as the person asks for it.
- While a MyISAM or Aria table exists (`pg_maintenance_tools_facts()` `myisam_tables`), its button opens a confirm: "Every table is read in full; while a MyISAM or Aria table is read, writes to it wait, API calls among them." All InnoDB: no confirm.

## How often is a broken table repaired?
- Once. CHECK TABLE answers a broken table with several rows (the error, then "Corrupt"); each is logged, the table gets one REPAIR and one state. Before #16600 every error row ran REPAIR again and added a state, so one table counted as two issues.

Related: docs/memory/ui/settings-maintenance-scan-fix.md, docs/memory/data/crashed-myisam-table-repair.md, docs/memory/data/table-engines-and-row-size.md
