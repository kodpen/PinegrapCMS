---
name: bug-hunt-areas-arrival-dates
description: Bug hunt of the arrival dates (2026-12-06, PR #13926): screens, list, quick edit, the checkout's offer and cut-offs; what was fixed, read clean, left
---

## Which area and files?
- The arrival date screens and list: `view_arrival_dates.php`, `add_arrival_date.php`, `edit_arrival_date.php`, `includes/fn/arrival_date_list_edit.php`, `includes/forms/arrival_date_form.php`; and how the checkout offers a date and checks its shipping cut-offs (`shipping.php`, `get_shipping_method.php`, `includes/fn/widgets_express_order.php`).

## What was fixed?
- The designed Express Order checkout listed an arrival date until midnight of its End Date, the purchase (`express_order.php`) only until `ECOMMERCE_END_OF_DAY_TIME`: after that hour a visitor could pick it and was refused on Purchase. The widget reads `pg_arrival_dates_offered_sql()` now.
- A shipping cut-off was looked up by the arrival day alone: the cut-off of a disabled or ended arrival date on the same day took a method off the checkout. `pg_arrival_date_cutoff()` (`includes/fn/store_lookups.php`) counts only an offered arrival date, the latest of two.
- All Shipping Arrival Dates showed a row as offered until midnight of its End Date; "Inactive" follows the checkout's end of day time now (`pg_arrival_date_offered_at()`).

## What read clean?
- The form's checks and values (blank date as soon as possible, real dates, end not before start, sort order), the cut-off rows' numbering and window, the quick edit (row id from the request, one field changed on the stored row, cut-off guard), delete with its cut-offs, the default switch, the custom latest date checked on the server, the database time zone set to the site's (`init.php`).

## What was left?
- A fixed arrival date stayed offered after its day had passed, until its End Date (#13933); fixed afterwards in `pg_arrival_dates_offered_sql()` (`commerce/checkout-arrival-date-offered.md`).
