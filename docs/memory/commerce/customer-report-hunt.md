---
name: customer-report-hunt
description: Bug hunt of the Customers Report screen and All Orders for Contact (2026-12-18): the fault fixed, what read clean, what was left as it is
module: customer_values, order_list
---

## What was the area, and what was read?
- `view_customer_report.php` (Value part, the CSV and Excel of top customers, Make a contact group, the Rhythm switch and its settings POST) and `view_orders_for_contact.php` (Edit Contact › View Orders), with the functions they call in `includes/fn/customer_values.php`, `order_list.php`, `ecommerce.php` (status and amount cells) and `auth.php` (access checks).
- The summary's counting was hunted before (`customer-value-hunt.md`), the Rhythm part in `customer-rhythm-hunt.md`; this hunt read the screens' side.

## What was fixed?
- All Orders for Contact showed no amber Awaiting Payment pill for a card payment left pending at the service (a `pi_` transaction id, `paid_at` 0), while the orders list showed it: the list never read `orders.transaction_id`, which `pg_order_awaiting_payment()` needs. The columns now come from `pg_order_contact_list_columns_sql()` (`ui/contact-orders-list.md`); test in `tests/view_orders_for_contact_test.php`.

## What read clean?
- Access: the report asks `validate_ecommerce_report_access()`; names, the top customers CSV and the Rhythm CSV ask the contacts right; Make a contact group asks role below 3, the contacts right and the audience tables, with the token; the rhythm settings ask the token and Manager. The contact's orders ask the contacts right, the contact's group (role 3) and the commerce right before any order is read.
- Escaping: the page title and breadcrumb are escaped by the shell (no double escape); the period, stage and cell values are whitelisted (`pg_customer_value_period_pick()`, `pg_customer_rhythm_stage_pick()`, `pg_customer_value_cell_from()`); the report's JSON is printed with `JSON_HEX_TAG`.
- Divide by zero: every tile, share and cohort cell checks its whole first and prints "–" or nothing.
- Money: value per customer is a float of minor units rounded by `pg_report_view_money()`; the CSV prints `number_format()` of the minor units; a market's order on the contact's list prints in its own currency and is exported as the shown text, not as a base number.
- Periods: 1 to 24 months are whole months before the summary's month (the last key of `months`, always present); All time shows the kept months and the current one.
- Counting: open carts are left out of the contact's list; cancelled orders stay listed with their pill.

## What was left as it is?
- The contact's list sorts the Total column by the raw minor units, so on a store with market orders a EUR total sorts among lira totals by its number, not its worth.
- A User (role 3) who opens All Orders for Contact with no `?id=` (from the session's last contact) is refused, as the access check reads only the address; the sort menu keeps the id, so the screen's own links work.
