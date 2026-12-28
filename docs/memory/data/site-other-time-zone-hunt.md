---
name: site-other-time-zone-hunt
description: Bug hunt of a site in another time zone than the server, read by a person in a third (2026-12-22, PR #17906): the eight faults, the rules they broke, what read clean, what was left
module: site_time_sql
---

## Which zone belongs where?
- An event, a booking, a shift or an order's day is on the site's clock. `get_absolute_time()` draws a date alone (`'type' => 'date'`) in the site's zone and a time alone (`'type' => 'time'`) in the signed-in person's: two such calls side by side mix them. Pass `'timezone_type' => 'site'` for a site clock time; for "now" and sign-ins use `pg_dashboard_v2_local_when()` (`includes/dashboard/v2/page_greeting.php`), both parts the person's.
- SQL reads every timestamp with the site's offset of today (`init.php`): `NOW()` and `CURRENT_DATE()` are the site's, `FROM_UNIXTIME(col)` and `UNIX_TIMESTAMP(col)` are an hour off for the other season. Use the helpers of `visitors/visitor-report-site-time.md`.

## What was fixed?
- New dashboard, Calendars card: an event's time was the person's beside the site's day. Volunteer check-in (`volunteer_check_in.php`): the same under the shift's hours.
- New dashboard, greeting card: the site's date beside the person's time; "today" and "yesterday" of the last sign-in were the site's.
- Form views and widgets: Submitted, Last Modified, Newest Comment and Newest Activity Date & Time (`get_standard_fields_for_view()`), shown and filtered an hour off, near midnight a day off.
- Orders: the figures over the list. Accounting and ad services: the daily counts and the start of their window. Sent messages: a waiting automatic campaign's next time.
- Calendar events, unpublish after N days (`job.php`): calendar days, not N times 86400 seconds.
- Tests: `tests/site_other_time_zone_test.php` (a fresh PHP for each pair of zones), `tests/site_time_sql_test.php`.

## What read clean?
- On a sandbox in Asia/Tokyo with rows 40 seconds apart over midnight: the Orders list, Submitted Forms and the Visitor Report put each on its own day for a range of one day.
- By reading: offer, coupon and shipping method dates (`CURRENT_DATE()`, `NOW()`), gift cards and store credit, page schedule, publish time of comments, start of an e-mail campaign, contact expiry, ERP invoice and payment dates, overdue counts and the audit log's range, GET /reports/sales and /reports/visitors, the dashboard's periods and goals, the Workspace calendar subscription and calendar sync (UTC), booking mail times.
- Decided, no fault: a repeating site event's .ics has floating times (`commerce/calendar-event-ics.md`).

## What was not looked at?
- Files other PRs held that day: the daily digest, scheduled actions, flows, recurring plans, order completion. ERP documents on paper and in mail were not printed or sent.

## What was left?
- Issues: membership days of a custom form (#17909), the Order Report's default period (#17910).
- `ad_conversions_ga4.php` reads a refund's DATETIME with `UNIX_TIMESTAMP()`: an hour off only for a refund sent across a clock change. The dry run of `campaign_profile_flow.php` averages waits the same way.
- A clock time that comes twice in autumn: PHP's `strtotime()` reads it as the first or the second by the zone (8.3: Los Angeles first, Berlin second). (confirmed 1, 2026-12-26: New York 01:30 first, Berlin 02:30 second)
