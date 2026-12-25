---
name: api-datetime-end-bound
description: External API datetime parameters: which forms are read (no relative words, no timestamp in milliseconds); a bare day as an end bound (to, *_to) counts to 23:59:59 site time (PR #4091)
---

## What does `to=2026-10-20` mean?
- Every `datetime` parameter named `to` or ending in `_to` is an end bound. A bare `YYYY-MM-DD` there counts to 23:59:59 of that day in the site's time zone (`date_default_timezone_get()`, set by init.php). An ISO-8601 value with a time, or a unix stamp, stays that exact moment.
- Start bounds (`from`, `*_since`) read a bare day as its 00:00; exclusive bounds (`*_before`) are not end bounds and stay that moment.

## Which values does a datetime parameter take?
- `api_time_split()` (`includes/api/time.php`) reads only: a unix integer; a day `YYYY-MM-DD` or basic `YYYYMMDD`; a day with a time (`T` or space, seconds and fraction optional) and an optional zone (`Z`, `+hh:mm`, `+hhmm`, `+hh`). A space before `hh:mm` or `hhmm` after a time is the `+` of a zone that was not escaped in the address (PR #19110). No zone means the site's zone. Anything else is 422.
- Eight digits are a basic ISO day, never a 1970 unix stamp. A day the calendar lacks (`2026-02-30`), an hour over 23 and relative words (`next monday`) are refused. Before, `strtotime()` took them in silence and filters returned the wrong rows (issue #5986).
- A moment past 9999-12-31 23:59:59 in the site's zone is refused (`api_time_split_unix()`), so a timestamp in milliseconds (`Date.now()`, 13 digits) is 422 on every `datetime` parameter. Before, it was read as seconds, year 58967: a gift card's `expires_on` was stored as 0000-00-00 (never expires), an order's `ship_date` / `delivery_date` likewise, and `updated_since` answered an empty list (issue #17692).

## Where is it done?
- Once, in the parameter reader: `api_validate_value()` (`includes/api/router.php`), case `datetime`, picks `api_time_parse_end_bound()` when `api_param_is_end_bound($name)` (both in `includes/api/time.php`), else `api_time_parse()`. MCP tool calls pass the same reader.
- A new end-bound filter is named `to` / `*_to` and compares `<=`; it needs no code of its own.

## Why?
- Read by `strtotime()`, a bare day was its 00:00, so `order_date <= to` left the last day out: GET /reports/sales `from=to=today` was always empty and GET /orders `date_to` missed that day's orders (issue #4022). GET /reports/traffic already counted its last day whole.

## Which routes does it touch?
- GET /reports/sales `to`, GET /orders `date_to`, GET /site-log `to`, GET /audit-log `to`: their descriptions in `api_schema()` say so.
- Visitor/traffic reports and the ERP `to` / `*_to` filters read only the day (`date('Y-m-d', …)`, `erp_api_day()`), so their answers did not change.
- Workspace `to` parameters are `string` YYYY-MM-DD, read by their own handlers.

## Tests
- `tests/api_end_bound_test.php`: names, Istanbul day end, a New York clock-change day, times and stamps kept, the router pin, the forms read, a moment past the year 9999.
