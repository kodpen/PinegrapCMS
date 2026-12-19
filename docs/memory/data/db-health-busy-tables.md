---
name: db-health-busy-tables
description: The table sweep (Database Health, Maintenance scan's Fix the selected) never gives a table every request writes the full row scan on MyISAM/Aria, so no API call waits for it (#16600)
module: system_status
---

## What went wrong before?
- Site Settings › Maintenance scan, Database Health ticked, Fix the selected: `pg_maintenance_job_database_deep()` → `check_and_repair_database_tables(true)` ran a plain `CHECK TABLE` (MEDIUM) on every table.
- On MyISAM or Aria that check reads every row under a read lock. Every API call writes `api_request_log` and `api_apps.last_used_timestamp`, so each call started during the check waited for it: 5.7 s for 8 million log rows (issue #16600). On a host with a request time limit (IIS FastCGI) such a call ends as an error.
- On InnoDB the same check holds no write: an `INSERT` during it took 9 ms.

## How is a table checked now?
- `pg_db_health_check_clause($table, $engine, $deep)` (`includes/fn/system_status.php`) gives what follows `CHECK TABLE`, or null to leave the table out.
- Routine sweep (hourly, dashboard): only the MyISAM family, `FAST QUICK`; InnoDB left out. Unchanged.
- Deep sweep (Database Health fix, System Status deep check, after a Database Engine move): every table in full (MEDIUM), except a busy table on the MyISAM family, which gets `FAST QUICK`. A busy InnoDB table keeps the full check.
- Busy tables: `pg_db_health_busy_tables()`, the tables a request writes on its way: `api_request_log`, `api_apps`, `api_rate_bucket`, `api_idempotency`, `api_devices`, `api_device_rate`, `oauth_clients`, `log`, `waf_log`, `waf_rate`, `waf_ip_reputation`, `banned_ip_addresses`. A new table written on every request goes into this list.

## What does a site with busy tables on MyISAM get?
- Their check is the cheap one: FAST checks only a table the server did not close cleanly, QUICK reads its index, not its rows. A crashed table, the case REPAIR TABLE exists for, is still found and repaired.
- Damage inside rows of a cleanly closed busy table is not looked for by the fix. The way to the full check is moving the table to InnoDB on the Database Engine screen (Storage Engine line).
- `REPAIR TABLE` (a write lock) runs only on a table the check found broken, as before.

## How is it tested?
- `tests/db_health_busy_tables_test.php`. Not timed against a database in CI.

Related: `crashed-myisam-table-repair.md`, `table-engines-and-row-size.md`, `ui/settings-maintenance-scan-fix.md`
