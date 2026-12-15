---
name: backups-administrator-only
description: Backups are the Administrator's (role 0): pg_backup_role_allowed() and the screens, actions, lists and menu rows that ask it
module: backup
---

## Who works with backups?
- The Administrator (role 0). `pg_backup_role_allowed($role)` in `includes/fn/backup.php` is the rule: true for `0` or `'0'`; false for every other role and for anything that is not a whole number (null, `''`). `tests/backup_administrator_only_test.php`.
- A Designer or a Manager reads the Last Backup check, its age and the Backups storage figure; the Backup Manager and the File Manager's Backups are not theirs.

## Which screens and actions ask it?
- Backup Manager (`backups.php`): `validate_area_access($user, 'administrator')`.
- The `software_backup` panel action (`pg_panel_software_backup()`, `includes/panel/software.php`): `'administrator'`, after the session check and before the token.
- The File Manager's Backups (`includes/explorer/handle_backups.php`): every handler (list, chmod, extract, upload, rename/copy/delete, compress) asks `pg_backup_role_allowed($user['role'])`.
- The File Manager screen (`view_folders.php`, `$explorer_backups`): its Backups rows (left tree and menu), its `?view=backups` start and its `?backup_download=` download; a refused role gets "Access denied".
- `pg_explorer_backup_root()` (`includes/explorer/archives.php`) resolves only for a signed-in Administrator (`USER_ROLE`), so every backup path, the File Manager's backup download included, resolves for the Administrator alone.
- `auto_backup.php` run from the web keeps its Manager gate: it writes the weekly automatic backup and shows none.

## Which rows and links are drawn only for the Administrator?
- Main menu: the File Manager's Backups row (`pg_explorer_side_quick()`) and System tools › Infrastructure › Backup Manager (`pg_settings_tool_groups()`; the Infrastructure group is left out when it holds nothing).
- The dashboard's Back up shortcut (gate `backups` in `pg_dashboard_v2_figure_gate()`).
- Settings › Updates and maintenance › Backups: the Backup Manager link in the card's heading. The card and its settings stay for whoever opens the category.
- Database Engine's Backup Manager button; the Last Backup line's Backup button in Maintenance and tools (`pg_maintenance_tools_list()`); Open Backups in the Maintenance scan (`pg_maintenance_scan_way_out()`).
- The System Status chips (`pg_system_status_chips()`) drop the Last Backup link for anybody else, as they drop Repair Software's (the checks are cached for every reader); the greeting's health advice passes over that check, and its backup advice is said to the Administrator only (`includes/dashboard/brief.php`).
- Operations alerts `backup_failed` and `backup_stale` (`pg_ops_alert_links_backups()`): the bell row, the device banner and the System Status Alerts row open the dashboard for a refused role (`pg_ops_alert_reader_url()`).
- Their e-mail: an address with an account of an allowed role gets the Backup Manager link; every other address (no account, or a refused role) gets the same alert without the link (`pg_ops_alert_email_batches()`, `tests/ops_alert_backup_email_test.php`).
- A new place that lists, downloads or links to backups asks `pg_backup_role_allowed()`.
