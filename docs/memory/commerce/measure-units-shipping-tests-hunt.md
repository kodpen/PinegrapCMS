---
name: measure-units-shipping-tests-hunt
description: Tests hunt of measure_units.php, site_time_sql.php and shipping_methods.php: what the edge-case tests cover, the window-end fault fixed, what read clean, what was left
module: measure_units, site_time_sql, shipping_methods
---

## Which tests cover these modules?
- `tests/measure_units_test.php`: the decimal reader with blank, letters, a lone separator, a trailing separator, a space grouping and a minus (dropped: no weight or size is below zero); kg and cm to the four-place column, half away from zero; the round trip at screen precision; a stored negative and no "-0"; empty list cells for a weight or size not set.
- `tests/site_time_sql_test.php`: a window starting, ending and ending a second before a clock change (New York); a one-second and a numeric-string window; Sydney's southern-hemisphere seasons; fixed offset, abbreviation, blank and unknown zones; the site's default zone; the format's quote and backslash escaping.
- `tests/shipping_methods_test.php`: the list's state word on the start and end second and for a row missing its fields; the service list against the real-time rule (FedEx none); the carrier a link sets; a driver's service list cleaned; odd posted links.
- Older tests of the same modules: `product_screen_units_test.php`, `site_units_lists_test.php`, `visitor_report_site_time_test.php`, `shipping_method_label_link_test.php`, `list_status_words_test.php`.

## What was found and fixed?
- `pg_site_time_shifts()`: `DateTimeZone::getTransitions($from, $to)` leaves out a change on its end second, so a row stored exactly on a change at `$to` kept the old shift, an hour off in the Visitor and Order Report day groups. It now asks up to `$to + 1`; the `> $to` filter keeps it right on a PHP that counts the end.

## What read clean?
- `pg_pb_measure_for_screen()`, `pg_measure_weight_text()`, `pg_measure_dimensions_text()`, `pg_shipping_method_list_state()` (same edges as checkout's `start_time <= NOW() AND end_time >= NOW()`), `pg_shipping_method_link_carrier()`, `pg_shipping_method_label_services_clean()`, `pg_shipping_method_label_link_decide()`.

## What was left?
- A weight under 0.00005 kg (0.0001 lb) shows as "0 kg" on a metric list, not an empty cell; harmless, unchanged.
- `api_reports_sales_zone_offsets()` (`includes/api/resources/reports.php`) calls `getTransitions($from, $to)` the same way; not checked whether its `$to` is inclusive.
