---
name: api-site-log-visitors-queue-hunt
description: Bug hunt of the Site API's visitor reports, GET /site-log and the walk-in queue routes (2026-12-22): what was fixed, what read clean, who is null in a site log entry
---

## What was the area?
- `includes/api/resources/visitors.php`, `site_log.php`, `queue.php` with their `api_schema()` rows and tests, and the functions they call, read only. PR `[iş] Bug hunt — Site API visitors, site log and queue`.

## Who is the user of a site log entry?
- `GET /site-log` gives `user` null for a visitor's entry and for the site's own jobs. Their writers store the literal `UNKNOWN` or `SYSTEM` (`pg_log_actor()`), which the route used to hand out as if they were usernames.
- The filters `user=UNKNOWN` and `user=SYSTEM` still find those entries, since they compare the stored value.

## What else was fixed?
- The default window (`api_visitors_window()`) was 29 or 31 days when a clock change lay inside it; it counts calendar days.
- `GET /reports/pages?page_id=` of a second page marked as home answered no row, though the root's row counts its visits (`api_reports_pages_of()`).
- Call next that lost to another call at the same desk, or met a desk closed meanwhile, answered `nobody_waiting` (`api_queue_call_refusal()`).
- A refused `POST /queue/tickets` named no `field` (`api_queue_join_field()`).

## What read clean?
- Visitors: the window's limits and the day count, hourly and daily periods, the dimensions against `pg_visitor_summary_dimensions()`, null for an empty value, the Google figures of an unlinked site, the AI report's fields against its schema.
- Site log: scope, filters, `LIKE` escaping, the cursor on `log_id`.
- Queue: role-3 scope and 404s, the desk rule, every refusal before the dry-run stop, the day read, the cursor, no link token in a list.

Related: docs/memory/api/api-visitor-reports.md, docs/memory/api/api-walk-in-queue-routes.md, docs/memory/ui/site-log-paging.md
