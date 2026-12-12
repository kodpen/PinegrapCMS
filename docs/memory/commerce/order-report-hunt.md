---
name: order-report-hunt
description: Bug hunt of the Order Report, its ready reports and GET /reports/sales, 2026-12-12: what was fixed, what was left, what read clean
module: order_report
---

## What was the area?
- `view_order_report.php`, `includes/fn/order_report.php`, `includes/fn/ready_reports.php`, the Ecommerce summary and Sales map cards' See all, and `GET /reports/sales` (`includes/api/resources/reports.php`).

## What did it fix?
- `GET /reports/sales?status=incomplete` counted every cart 0: carts are now summed from their active lines and recipients' shipping (`api/api-sales-report-periods.md`).
- The sales report's periods had no gift card or installment charge, so their figures missed the total of an order with either; both are now answered.
- A new or ready report saved with Save & Run opened on the default 31 days, not the period on screen (`order-report-ready-strip.md`).

## What was left, and why?
- Summarize by Card Number prints a plain stored number in full to a role-3 user without the card data right: issue #15150, fixed with the helper of PR #15132 once it lands.
- A save that comes back with an error from a ready report returns to `view_order_report.php` without `?ready=`: the typed fields stay, the heading loses the title and the strip marks none. Harmless; not changed.
- The API's `interval` and `status` are refused by the schema's enum before the handler; not re-checked there.

## What read clean?
- Default filters, group keys without case, cart figures and shipping, form state after a save error, date filter parsing and the "day(s) ago" check, the date changer's range validation, sorting by count and total, shares of a zero whole.
- Ready reports: the registry, `?ready=` (exact keys, another screen's refused, an id wins), `&days=` (1 to 366), the range from today's midnight across a clock change, the strip, the Sales map and Ecommerce summary cards' See all.
- `GET /reports/sales`: zone stretches across Berlin's changes, the 401-row cut refused with 422, money in base at each order's rate.

Related: docs/memory/commerce/order-report-screen.md, docs/memory/commerce/order-report-ready-reports.md, docs/memory/api/api-sales-report-periods.md
