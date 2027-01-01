---
name: shipping-report
description: Shipping report (view_shipping_report.php): which orders it counts, how its period is read and kept, the longest period, the figures and line over its table
---

## Which orders does it count?
- Lines of `complete` or `exported` orders only, the set its heading links open in the order list (`status=complete_or_exported`). Before #5716 it excluded only `incomplete`, so cancelled orders' lines were counted as still to ship and the linked list did not show them.
- A line whose product was deleted counts too, under the name the order kept and without a link (`pg_shipping_report_line_product()`, `includes/fn/store_lookups.php`, #19282): it still has to be made and sent. Before, the query left it out, so the kitchen's count was short.

## How are the lines read?
- Summed by the database, `pg_shipping_report_sql()` (`includes/fn/shipping_report.php`): [[customer-and-shipping-reports-speed]].

## What is Shipped and Unshipped?
- Units, by `pg_order_line_shipped_units_sql()` (`order-shipped-from-facts.md`): a line's shipped quantity, or all of it when none was typed and its address has a parcel that left (#19594, `units-to-send.md`). Before, an order with only a tracking number stayed Unshipped for ever.
- Unshipped is what `pg_order_item_units_to_send_sql()` says: a unit refunded before it was sent is under none of the three (#20255); before, a florist made the bouquet of a refunded recipient. Any is sent plus still to send.
- The ship date only names a unit's column; moved pre-orders: [[preorder-moved-day]].

## How is the period read?
- `pg_shipping_report_period()` (`includes/fn/shipping.php`) takes the address's `start_date`/`end_date` as a pair; a date left out comes from the session. An impossible date or an end before the start leaves the session's period as it was; a broken stored period, or none, gives two weeks from today. Only the result is written to the session (#5724: an inverted period was drawn with no day columns, the arrows walked backwards, and it stayed in the session).
- A period longer than `PG_SHIPPING_REPORT_MAX_DAYS` (93, one column a day) is cut at that length.

## What does the screen draw over the table?
- The shared view (`ui/report-view.md`, #8811): figures from the Grand Total row by `pg_report_view_shipping_figures()` (Products, No date only when there are any (`shipping-report-no-date.md`), Before, In this period: the days summed, After, Total; units of the status chosen), then "Units by ship date", a line of one point per day of the period as the day columns count them (`pg_report_view_shipping_chart()`; none for a one-day period or with no unit in it).
- The toolbar keeps the status and the period arrows: the screen has no saved settings, so no settings drawer and no ready report.
- Since #8981 (look A, `ui/look-report-screens.md`) the status is a segmented row of links (`?status=any|unshipped|shipped`, kept in the session as before) in place of the select that sent itself; "Ship Date Adjustments" stays in slot 2.

## Which days do the heading links open?
- A day heading opens that ship date in the orders list (`date_type=ship_date`, the status's `shipping_status`). "Before", "After" and "Total" run from the earliest to the latest ship date the report counted, at least the day before and after the period (`pg_shipping_report_link_bounds()`, #13909); before, they stopped at 2000 and 2030.

## In which order are the rows and how are the days named?
- Most units first; equal totals in product name order, A to Z (`pg_shipping_report_sort_products()`; before #16422 `rsort()` put them Z to A).
- A day heading and chart point read weekday, then "13 Nov", or "Nov 13" on a month-day site (`pg_shipping_report_day_name()`).

## How wide is the table?
- The day columns are `.pg-report-day` (6 px sides, RS8c): fourteen days fit at 1440 px; a longer period scrolls inside the table's frame. The period text is the shared shape.

## Where are the rules pinned?
- The period rule in `tests/shipping_report_period_test.php`, the status filter by a source check there.
