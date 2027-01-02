---
name: application-access-sign-in-refused
description: The notice with Fix in Application Access's "MCP with sign-in" guide while the web server's own file answers 403 under /.well-known/: when it stands, who gets Fix, what it reads
module: maintenance_tools
---

## Why does the sign-in guide carry a notice?
- An update never writes the web root's `.htaccess`. A file from 2026.4.10 hides dot files and has no block `well-known`, so Apache answers 403 under `/.well-known/` and an assistant cannot connect by sign-in. The person saw that in the connecting program alone and did not think of the dashboard.

## When does it stand?
- While the file has the block `hidden` and lacks `well-known` (`pg_maintenance_tools_sign_in_refused()`). Not for another missing rule, not without the `hidden` block (nothing refuses the address then), not when the file is missing, unreadable or broken. IIS and nginx have no such block.
- Only the file's text is read, by the dashboard check's `pg_server_config_scan()`; the server is not asked.

## Where, and who gets Fix?
- At the head of the guide (`rules_role`, `app_drawer_view.php`): on an application's Connect tab and in step 3 of New application.
- An administrator gets the dashboard's own Fix (`pg_maintenance_tools_rules_job()`, action `server_config_repair`): it adds every missing block, and the notice says so. A designer or a manager reads who can add it.
- The answer opens under the button; the notice goes at the next page load.

Related: docs/memory/api/application-access-drawer-guides.md, docs/memory/ui/settings-maintenance-tools.md, docs/memory/platform/server-config-web-root-rules.md
