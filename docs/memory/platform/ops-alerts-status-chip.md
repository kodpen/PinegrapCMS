---
name: ops-alerts-status-chip
description: The System Status Alerts chip on both dashboards: a record of what was sent, Sent / Still open / Resolved per row by the code's holds fact, the link by role, when the chip warns
module: ops_alerts
---

## What does the System Status Alerts chip say? (decisions-made-product-152.md)
- A record of what was sent, the last alert of each code in 7 days: every row "Sent · <when>" and a link to its place. The row carries the code (`alert_code`); `pg_system_status_detail_for()` picks the link for the reader (`pg_ops_alert_row_href()`: `pg_ops_alert_visible()`, `pg_ops_alert_bell_url()`), as the checks are cached for every reader. Called by `pg_system_status_chips()` (new card) and `pg_maintenance_tools_list()` (widget 2's jobs column, where the line is "Operations Alerts").
- Where the reading can tell, "Still open · Sent <when>" in the alert's tone or "Resolved" with the success dot (`pg_ops_alert_row_state()`, `pg_ops_alert_row_dot()`).
- The code's optional `holds` in `pg_ops_alert_codes()` names the fact: `backup_age` (backup_stale, Last Backup's age), `cron` (cron_stalled, Scheduled Tasks), `storage` (storage_unreachable, `pg_os_health_recent()`), `security` (security_finding, an open high or critical finding, the API's `at_risk`), `integrity` (the integrity check's last answer; none while it could not compare), `base_move` (base_move_stuck, `commerce/base-currency-move-sale-places.md`). Without one: a neutral "Sent" row.
- The chip warns only while a row is still open (`pg_ops_alert_chip_color()`); otherwise grey (`info`), keeps "N in 7 days", is not among the card's warnings. Its note under the rows: a resolved alert stays listed for a week. PR fixing #13007.

Tests: `tests/ops_alert_status_rows_test.php`.
Related: docs/memory/platform/ops-alerts.md, docs/memory/platform/ops-alerts-bell.md, docs/memory/ui/dashboard-system-status-gauge.md
