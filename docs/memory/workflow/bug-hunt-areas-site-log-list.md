---
name: bug-hunt-areas-site-log-list
description: Bug hunt of the Site Log list (2026-12-09): error_log times read with their zone, the Warning type read from the level only, the year selects holding the range; what was read clean
module: site_log_list
---

## What was read?
- `includes/fn/site_log_list.php` (range, sort, description cell, type, row, count, source and its gate) and `view_log.php` (date range, quick ranges, View All, advanced filter selects, the error_log merge, the Delete buttons, the panel JavaScript errors card).

## What was fixed?
- error_log times: PHP writes `[09-Dec-2026 10:00:00 UTC]` in the zone of the process that logged it; the screen cut the zone off and read the time in the site's zone, so on a UTC+3 site an entry stood three hours early and could fall out of the range. `pg_site_log_list_entry_time()` reads the zone with the time when `DateTimeZone` knows it; without one the site's zone stays.
- The Warning type: `pg_site_log_list_type()` matched the word "warning" anywhere in the entry, so a fatal error whose message, file name or request address held it (`/blog/warning-signs`) sat under the Warning filter with the yellow badge. Now only the level at the start counts: `PHP Warning:` or the software log's `warning:`.
- The advanced filter's year selects offered only the oldest entry's year to this year: the "Last 30 Days" range in January after the log was emptied (or with an empty log) showed an empty Start year. `pg_site_log_list_years()` always holds the range's years, kept between 1970 and this year.
- Tests: `tests/site_log_list_test.php`.

## What was read clean?
- The range: whole numbers, stop never before start, a reversed date range swapped (`pg_list_period_ordered()`), one day from 00:00:00 to 23:59:59 in the site's zone; the sort with its `log_id` tie level; the description escaped by `convert_text_to_html()`, the location title escaped; the row id unique per error_log file; the gate (role <= 2) the same on the screen and in `list_table_rows`.

## What was left, and why?
- `pg_error_format_line()` (`includes/fn/errors.php`) writes its date without a zone, in the zone current at the time; an error before `init.php` sets the site's zone is read hours off. Outside the hunt's files.
- `pg_site_log_list_count()` has no caller; not a fault a user meets (clean-up is an audit proposal).
- A description over 300 bytes is clipped even when it fits in three lines, so "Show More" opens nothing new; looks only.
