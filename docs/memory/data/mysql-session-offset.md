---
name: mysql-session-offset
description: The MySQL session's time zone offset: the one function that sends it, zones past +13:00 (Kiritimati, Chatham) that MariaDB refuses, what reads an hour behind there
module: site_time_sql
---

## Who sends SET time_zone?
- `pg_site_session_zone_set()` (`includes/fn/site_time_sql.php`) alone; `tests/mysql_session_offset_test.php` refuses another place. `init.php`, `includes/db_guard.php` (a reopened connection), `pg_sync_mysql_timezone()`, `includes/record_files.php` and `import_design.php` call it.
- It sends the zone's own offset (`date('P')`), one query. Only when the server refuses it and it lies past what every server takes, the nearest one goes after it. A refusal never ends the request.
- It remembers what the connection took. `pg_site_session_offset()` answers it (without a set connection: `date('Z')`), and the helpers of `visitors/visitor-report-site-time.md` count their shifts from it.

## Which zones go past what a server takes?
- MariaDB, and MySQL before 8.0.19, take -12:59 to +13:00; MySQL from 8.0.19 -13:59 to +14:00.
- Of every zone a site can have: Pacific/Kiritimati and `Etc/GMT-14` (+14:00 all year), Pacific/Chatham and `NZ-CHAT` (+13:45 in summer, late September to early April). None goes below -12:59. The pick list of Site Settings has none of them; the installer takes them (from the country or the browser), and the settings show them as "Custom".
- Symptom before (#20725): every request of such a site ended on the database error page, the settings screen too.

## What is still behind on such a site?
- `NOW()`, `CURRENT_DATE()`, `CURRENT_TIME()` and a plain `FROM_UNIXTIME()` are an hour (Chatham: 45 minutes) behind the site's clock where the server refuses the offset; `pg_site_*_sql()` is right. A date in new SQL comes from PHP or from these helpers.
- What that touches: offers, key codes and shipping methods begin and end late, a shipping method is offered past its cut-off time, scheduled comments and campaigns go out late, a pre-order line's access opens late, refund and ship dates written by SQL.
- A named zone would be exact, but most hosts have no time zone tables.

## What if a list searches dates in the reader's own zone?
- `pg_site_time_sql()` with a zone and no `$now` counts from the session's offset. Before, it took the session to be in the reader's zone, so the dates in the search of Gift Cards and Key Codes (`pg_commerce_list_moment_search()`) were the site's, not the ones the reader saw.

Related: docs/memory/visitors/visitor-report-site-time.md, docs/memory/data/site-other-time-zone-hunt.md
