---
name: bug-hunt-areas-maintenance-health
description: The bug hunt of maintenance mode and health.php (2026-12-01): who passes the gate, the visitor's page and status, the health answer; what was fixed and read clean
module: maintenance_mode
---

## Which area was hunted?
- Maintenance mode on and off, who still gets in (admins, API, cron, assets), the page and status a visitor gets, and `health.php` (statuses, codes, what an anonymous caller learns, maintenance and a database that does not answer).
- Read: `includes/fn/maintenance_mode.php`, `get_page.php` (the gate), `health.php`, `router.php` and `includes/fn/page_cache.php` (serve, decide), `output_error()` and `get_error_screen()`, the error page widget's 503 flags, `includes/settings/maintenance.save.php`, the card's state in `prep.php`, the System Status tile, `GET /system/status`, "Go live".

## What did the hunt's PR fix? (#12614)
- A timed maintenance whose end passed left the router's page cache off until the switch was saved off: `pg_page_cache_lookup()` read only `maintenance_mode` (`pg_page_cache_maintenance_holds()`).
- During maintenance a page drawn for an address on the list went out `Cache-Control: public, s-maxage`: a CDN in front kept it and showed the open site to every visitor (`pg_page_cache_decide()` reason `maintenance`).

## What was read clean?
- The gate sits only in `get_page.php`; files, robots.txt, sitemap, the panel, `api.php`, MCP and the jobs pass; staff role < 3 and listed addresses (`waf_client_ip()`) pass; the 503 carries Retry-After and `no-store`.
- `health.php`: no session, `{status, cron_age}` only, maintenance before `cron_stalled`, Retry-After; a database down answers from the guard (503 overload, 500 broken).
- The save: a bad address, a bad time or a passed end while switching on refuses; the end time is read and shown in the site's zone; switching logs and drops the System Status cache, as "Go live" does.

## What was judged decided, not a fault?
- A monitor gets 503 during planned maintenance; `cron_age` is shown to anyone; endpoints a page posts to (payment callbacks) keep working (`platform/maintenance-mode-health.md`).
