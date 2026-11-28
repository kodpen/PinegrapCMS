---
name: rerun-dropped-tables
description: A step touching a table a later 2026 version drops or renames (custom_apps, erp_parasut_log) checks install_table_exists() first, so the steps rerun from 2026.
---

## Why does a rerun from 2026 need table checks in old steps?
- The Repair Software card ("Run the database upgrade steps again") reruns every step from the chosen version on a database that has already passed the later ones. A table a later step dropped or renamed is gone there, and `install_add_column()` / `install_add_index()` on it, or a raw `SELECT` / `UPDATE`, stops the chain with MySQL error 1146.
- So any step that touches such a table asks `install_table_exists()` first and writes a skipped line otherwise. A first run is unchanged: the table is still there until the version that removes it.

## Which tables does this cover today?
- `custom_apps` (dropped in 2026.4.4): 2026.1 adds `permissions` only while it exists; 2026.1.3 adds `api_key_hash`, its index and the key backfill only while it exists (the `user` part of 2026.1.3 still runs). Symptom fixed: "The upgrade stopped at version: 2026.1 … Table 'custom_apps' doesn't exist" (issue #12302).
- `erp_parasut_log` (renamed to `erp_edoc_log` in 2026.4.4, step 4.62): the 4.43 create is skipped while `erp_edoc_log` exists; before, a rerun made an empty `erp_parasut_log` next to the renamed table.
- `waf_log` is dropped in 2026.2.6 only in its old shape and created again in the same function, so earlier steps need no check. `local_sale_history*` (2026.1.5) is touched by no 2026 step.

## What keeps it so?
- `tests/migration_rerun_dropped_tables_test.php` reads the 2026 migration sources in version order, finds each table dropped (and not created again in the same function) or renamed, and fails when an earlier function names it without `install_table_exists()` of the old or the new name.
- The install check CI job (`tools/check_install.sh`) installs and reinstalls but does not rerun from 2026: that needs a signed-in admin session on the upgrade screen.
