---
name: backups-designer-and-administrator
description: Backups: Designer and Administrator see, take and download (pg_backup_role_allowed()); the Administrator alone changes or restores (pg_backup_change_role_allowed()); a Manager sees none
module: backup
---

## Who works with backups?
- See, take, download: the Administrator (0) and the Designer (1), `pg_backup_role_allowed($role)`. Change (delete, rename, copy, upload into, extract, compress, permissions) and restore: the Administrator only, `pg_backup_change_role_allowed($role)`. Both in `includes/fn/backup.php`; a value that is not a whole number (null, `''`, `' 1'`) is no role. `tests/backup_roles_test.php`.
- A Manager (2) sees none of it: he reads the Last Backup check, its age and the Backups storage figure only. Decision: `workflow/decisions-made-product-232.md`.
- A refused door gives the panel's "Access denied" page: `pg_backup_validate_access($user)`.

## Which screens and actions ask it?
- Backup Manager (`backups.php`): `pg_backup_validate_access()`. Its Delete button and the delete post: `pg_backup_change_role_allowed()`; the heading reads "Take or download website backups." without it.
- The `software_backup` panel action (`pg_panel_software_backup()`, `includes/panel/software.php`): `pg_backup_validate_access()`, after the session check and before the token.
- File Manager's Backups (`includes/explorer/handle_backups.php`): the list asks `pg_backup_role_allowed()`; chmod, extract, upload, rename/copy/delete and compress ask `pg_backup_change_role_allowed()`.
- File Manager screen (`view_folders.php`): `$explorer_backups` draws the Backups rows (left tree, menu) and the `?view=backups` start; `?backup_download=` asks `pg_backup_validate_access()`. `canChangeBackups` offers upload, drop, extract, compress, permissions, rename, duplicate and delete; Create Backup, Open and Download stay for the Designer.
- `pg_explorer_backup_root()` (`includes/explorer/archives.php`) resolves only for a signed-in role that sees backups (`USER_ROLE`).
- Restore runs on the installation screen, not in the panel.
- `auto_backup.php` run from the web keeps its Manager gate: it writes the weekly automatic backup and shows none.

## Which rows and links follow pg_backup_role_allowed()?
- Main menu: the File Manager's Backups row (`pg_explorer_side_quick()`) and System tools › Infrastructure › Backup Manager (`pg_settings_tool_groups()`; the group is left out when empty).
- The dashboard's Back up shortcut (gate `backups`, `pg_dashboard_v2_figure_gate()`); the greeting's backup advice (`includes/dashboard/brief.php`).
- Settings › Updates and maintenance › Backups: the Backup Manager link in the card's heading; the card stays for whoever opens the category.
- Database Engine's Backup Manager button; the Last Backup Backup button (`pg_maintenance_tools_list()`); Open Backups in the Maintenance scan (`pg_maintenance_scan_way_out()`); the System Status chips' Last Backup link (`pg_system_status_chips()`).
- Operations alerts `backup_failed` and `backup_stale` (`pg_ops_alert_links_backups()`): bell row, device banner and System Status Alerts row open the dashboard for a refused role (`pg_ops_alert_reader_url()`).
- Their e-mail: an address with an account of an allowed role gets the Backup Manager link; every other address gets the same alert without it (`pg_ops_alert_email_batches()`, `tests/ops_alert_backup_email_test.php`). Slack, Teams and Telegram keep the link.
- A new place that lists, downloads or links to backups asks `pg_backup_role_allowed()`; one that changes a backup asks `pg_backup_change_role_allowed()`.
