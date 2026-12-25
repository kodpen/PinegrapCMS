---
name: shipping-report-no-date
description: Shipping report: units of an address without a ship date are counted in a "No date" column between the product and "Before", with a figure and a line under the table; none, no column
module: report_view, store_lookups
---

## Where do the units without a ship date stand?
- In a column of their own, "No date", between the product and "Before" (`view_shipping_report.php`). It is drawn only when the report has at least one such unit; a shop whose orders all carry a date sees the report without it.
- They are the same rows as the other columns (complete and exported orders, the status chosen, a pickup address too) and the same units (`pg_order_line_shipped_units_sql()`): still to send under Unshipped, sent under Shipped, both under Any.
- Total and Grand Total include them: No date + Before + the days + After = Total, in the table and in the figures over it (`pg_report_view_shipping_figures()` adds the "No date" figure when it is above zero). The chart draws days alone.
- "No date", "Before" and "After" take the day columns' narrow sides then (`.pg-report-day`), so fourteen days and the Total still fit at 1440 px.

## Which symptom did it fix?
- The query asked for a ship date, so an address without one was missing from the report and nothing said so. A method with no Handling Time and no Base Transit Time stores no date (#19825, `shipping-method-no-days-no-estimate.md`), so in such a shop the report left out most of what still had to be made and sent. An order whose date was emptied, or made without one, was missing too.

## What does the line under the table say?
- One sentence, only with the column: why the units have no ship date, and that it is entered on the order.

## Who else reads these figures?
- Nobody: the report has no Excel, print, scheduled or API form, and the assistants do not read it. `shipping-today.md` and the scorecard count other things.

## What does the heading open?
- All Orders with the orders the column counts (`orders-without-ship-date.md`). The "Before", "After" and "Total" links are ranges of ship dates, so the list "Total" opens leaves these orders out.

## Where are the rules?
- The rows and the Grand Total: `pg_shipping_report_count()`; which column a ship date belongs to: `pg_shipping_report_column()` (`includes/fn/store_lookups.php`), a date that is empty or `0000-00-00` is "no_date". A line whose address row is gone is not counted, as before.
- Tests: `tests/shipping_report_no_date_test.php`.

Related: docs/memory/commerce/shipping-report.md, docs/memory/commerce/shipping-method-no-days-no-estimate.md, docs/memory/commerce/order-shipped-from-facts.md
