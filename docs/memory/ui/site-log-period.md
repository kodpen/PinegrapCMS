---
name: site-log-period
description: The Site Log's period: quick choices, Start and End date fields in Advanced Filters, the address (from, to), old addresses with six values, a date that cannot be read, View All
module: site_log_list
---

## How is the Site Log's period chosen?
- The quick choices Today, Last 7 Days, Last 30 Days (the default) and View All stand above the list. Advanced Filters has two date fields, Start and End (`data-pg-date`, text inputs as on the Audit trail). Before, it had month, day and year selects, twice.
- Whole days in the site's time zone, the End day included.

## What does the address carry?
- `from` and `to`. The screen's own links write ISO (`from=2026-12-01&to=2026-12-23`); the form sends what its fields hold, in the site's date order. `pg_date_input_iso()` reads both.
- An old address or bookmark with the six values (`start_month`, `start_day`, `start_year`, `stop_…`) still opens the same days. `from` or `to` wins when both forms are there.

## What does an empty or unreadable date do?
- Both empty: Last 30 Days. Only Start empty: from the oldest entry. Only End empty: to today.
- A date that cannot be read bounds nothing, stays in its field and gets "Enter a valid date." under it.
- An End before the Start is turned round (`list-period-order.md`).

- A day outside 1970-01-02 to 5000-12-31 is moved to the nearest of the two. Before, a year such as 1900 in the address ended in "Access denied".
- Opening or closing Advanced Filters keeps the period; before, it fell back to Last 30 Days.

## What if the oldest entry could not be read?
- The screen stands with the notice of `log-screens-one-notice.md`; View All then has no first day: a dash in its place, never 1970 or today.

## Where is it worked out?
- `pg_site_log_list_period()` in `includes/fn/site_log_list.php`, pure; tests in `tests/site_log_list_test.php`.

Related: docs/memory/ui/log-screens-one-notice.md, docs/memory/ui/pg-date-stores.md, docs/memory/ui/site-log-paging.md
