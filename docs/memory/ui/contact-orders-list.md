---
name: contact-orders-list
description: All Orders for Contact (view_orders_for_contact.php): open carts left out, a Status column with the orders list's status pills, paid_at probed, each total in its order's currency
---

## Who may open it?
- A role below 3, or a User (role 3) with the commerce right: `validate_ecommerce_access()` runs before any order is read, as on the orders list. Before the Contacts list and Edit Contact bug hunt PR, a User without it opened the address by hand and saw the contact's order numbers, totals and statuses, though Edit Contact hides View Orders from them.

## What does the list show?
- `view_orders_for_contact.php` (Edit Contact › View Orders) lists the contact's rows of `orders` whose `status` is not `incomplete`: an open cart has no number and a zero total, and the contacts list's My Customers view leaves it out too, so the two screens agreed on nothing (#5334). The count and the page share the one `$where`.
- A Status column (sortable, code `status`) draws `pg_order_list_status_html($row, $paid_at_column_exists)`, the Status cell of the orders list: the order pill, an amber Awaiting Payment pill and the Paraşüt mark.
- The row is read by `pg_order_contact_list_columns_sql()` (`includes/fn/order_list.php`): `status`, `payment_method`, `transaction_id`, `parasut_exported`, `parasut_invoice_id` and, when `pg_schema_has('orders', 'paid_at')`, `paid_at` and `gift_card_short`.
- Without `transaction_id` a card payment left pending at the service (a `pi_` id, `paid_at` 0) showed no Awaiting Payment pill here while the orders list showed it (fixed by the Customer report and contact orders bug hunt).
- The Total cell is `pg_order_list_amount_html($status, $row['total'], null, $row)`, the orders list's amount cell: a market's order prints in the currency it was charged in (the row reads `charged_currency`, `charged_rate` when `pg_order_charged_ready()`). Before the commerce bug hunt that fixed it, the cell wrote every total with the base symbol, so a EUR order of 50.00 read as 50,00 lira on a lira store.
- Test: `tests/view_orders_for_contact_test.php`.

Related: docs/memory/ui/contact-shared-form.md
