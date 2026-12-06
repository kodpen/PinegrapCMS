---
name: bug-hunt-areas-advanced-filters
description: Bug hunt of the list screens' Advanced Filters (2026-12-06, #13909): Submitted Forms reopened on stale forms and the shipping report's 2000/2030 links fixed, what read clean
module: advanced_filters
---

## Which area was read?
- `includes/fn/advanced_filters.php` and the Advanced Filters parts of `view_orders.php`, `view_contacts.php` (with `includes/fn/contact_list.php`), `view_submitted_forms.php` (with `includes/fn/submitted_form_list.php`), `view_shipping_report.php` and `includes/sales_map.php`, with their tests.

## What did the hunt fix?
- Submitted Forms: turned on again, the Advanced Filters kept the forms ticked the last time, so a form picked in the Custom Form list while they were off was lost and the list changed to the old boxes. The request loop no longer copies `advanced_filters`; `pg_submitted_form_list_advanced_toggle()` drops `custom_forms` when the filters go on from off, as Contacts does (`ui/contact-user-list-view-kept.md`).
- Shipping report: "Before" opened the orders list from 1 January 2000 and "After"/"Total" up to 31 December 2030, so a line shipping outside those years was counted but its order left out of the list. `pg_shipping_report_link_bounds()` (`includes/fn/shipping.php`) takes the earliest and latest ship date counted, at least the day before and after the period.
- Test: `tests/advanced_filters_hunt_test.php`.

## What read clean?
- Orders: every text filter is escaped through `pg_list_like_pattern()` + `escape()`, picklists are checked against their lists, the period ends at 23:59:59 in the site time zone (ship date as `Y-m-d`), every export uses the list's joins, `$where`, status, type and quick filter, Clear and the count pill read `pg_order_advanced_filters_empty()`, the sales map's exact country is dropped once the field changes.
- Contacts: bound values, the groups' unticked boxes (`contact_groups_sent`), the toggle, the export and Merge on the same filter.
- Submitted Forms: bound values, field filters by name, the export on `pg_submitted_form_list_filter()`, all forms unticked lists nothing.
- Sales map links: fresh view, `type=any`, period from midnight.

## What was left?
- Orders' text filters test the value's truth (`if ($value)`), so a box holding only "0" filters nothing while the count pill counts it.
