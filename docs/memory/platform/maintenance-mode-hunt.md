---
name: maintenance-mode-hunt
description: Bug hunt of maintenance mode and health.php (2026-12-20, #17080): end time in the skipped spring hour; what read clean; what was left as issues
module: maintenance_mode
---

## What was looked at?
- `includes/fn/maintenance_mode.php`, `health.php`, the Maintenance Mode card and its save (`includes/settings/maintenance.php`, `maintenance.save.php`, `prep.php`), the gate in `get_page.php`, the router's page-cache check, the System Status tile, the API field, the settings row.
- Sandbox: `/`, an unknown page, `/en/`, `?page[]=x` and POST answer 503 with Retry-After (3600, or the seconds to the end) and `Cache-Control: no-store`; sitemap, robots, the panel's sign-in, forgot and set password, `api.php` answer 200; an admin and a listed address see the site; a passed end opens it.
- health.php: `maintenance` 503 with Retry-After, `cron_stalled` 503 (general job 10,000 s old), `ok` 200, database stopped 503 from the guard; no Set-Cookie and no session file.

## What was fixed? (#17080)
- An end time in the hour the clocks skip on the spring change (02:30 on 2027-03-28 in Berlin, 2027-03-14 in Chicago) was refused with "The end time is not a date and time.": `pg_maintenance_until_parse()` read it in the site's zone and asked it to read back as typed. Now it is checked in UTC and read in the site's zone, so it is the moment an hour later (`maintenance-mode-end-time.md`).

## What read clean?
- `pg_maintenance_holds()`, `pg_maintenance_retry_after()`, `pg_maintenance_passes()`, the gate's order (main-host redirect, then the gate, before tracking), the "being set up" message, `pg_health_verdict()`, the save's refusals (`pg_maintenance_until_refused()`), the zone of the card's value, the row, tile and API reading the same `pg_maintenance_holds()`.

## What was left?
- #17083: `registration_entrance.php`, `membership_entrance.php` and the other `get_*_screen()` of `includes/fn/forms.php` draw the site's page of their type while maintenance holds (only login and forgot password are kept to the panel).
- #17082: WhatsApp marketing messages and store-credit expiry e-mails are not on `pg_cron_maintenance_waiting()`; back-in-stock notices and volunteer calls asked to the architect.
- #17084: System Status keeps the "on" tile up to ten minutes after the end time (its cache), while the API says inactive.

Related: docs/memory/platform/maintenance-mode-health.md, docs/memory/platform/maintenance-mode-end-time.md
