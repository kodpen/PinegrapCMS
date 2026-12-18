---
name: shipping-report-hunt
description: Bug hunt of the Shipping Report and the Carrier Scorecard (2026-12-18, PR #16422): row order and day headings fixed, what read clean, what was left
---

## Which hunt read the area?
- 2026-12-18, `[iş] Bug hunt — Shipping report and carrier scorecard` (#16422): `view_shipping_report.php`, `view_carrier_scorecard.php`, `pg_shipping_report_*()` in `includes/fn/shipping.php`, the shipping parts of `includes/fn/report_view.php` and `includes/fn/delivery_scorecard.php`, in code and unit tests; no screen opened.

## What was fixed?
- Shipping Report: products with the same total were listed Z to A. `rsort()` on the rows compared them field by field (total, then name). Now `pg_shipping_report_sort_products()`: most units first, equal totals in the query's name order (A to Z), stable on PHP 7 too.
- Shipping Report: the day headings and the chart's day names always read "13 Nov", also on a site set to month-day dates, while the period text beside them read "Nov 13". The screen computed the format and never used it. Now `pg_shipping_report_day_name()` writes "Nov 13" there.
- Shipping Report (#16484): a day-dot language in day-month order (German) read "Fr" / "18 Dez." under the period "Fr., 18. Dez. 2026". `pg_shipping_report_day_name()` now cuts the heading from `pg_date_pattern('short'/'plain', …, false)`: weekday "Fr.", day "18. Dez.", the chart name "Fr., 18. Dez." (third element). English and Turkish read as before.
- Tests: `tests/shipping_report_hunt_test.php`.

## What read clean?
- Shipping Report: the period rule, the status filter and its quantity per status, the heading links' bounds and rights, the figures and chart, the empty state, escaping of product names, the gate (`validate_ecommerce_report_access()`).
- Carrier Scorecard: month key check and clamp, month bounds in site time, the paged read and its order filter, tallies, shares (no division by zero: no parcel gives a dash), median, "Too few parcels", Excel, the arrival check. Two earlier hunts read it (`delivery-tower-hunt.md`).

## What was left?
- The Shipping Report's day headings link the orders list without `shipping_status=shipped` when the status is Shipped: the list's Shipped means fully shipped orders, the report counts every line with a shipped unit, so the wider list is kept on purpose.
- The Shipping Report has no shipping-on check, unlike the scorecard; the menus show it only with commerce on.

Related: docs/memory/commerce/shipping-report.md, docs/memory/commerce/delivery-tower-hunt.md
