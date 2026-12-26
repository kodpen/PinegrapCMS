---
name: contact-orders-list
description: All Orders for Contact (view_orders_for_contact.php): read 100 rows at a time, who may read a batch, open carts left out, status pills, totals in the order's currency, the search
module: contact_order_list
---

## Who may open it?
- A role below 3, or a User (role 3) with the commerce right: `validate_ecommerce_access()` runs before any order is read, as on the orders list. Before the Contacts list and Edit Contact bug hunt PR, a User without it opened the address by hand and saw the contact's order numbers, totals and statuses, though Edit Contact hides View Orders from them.
- A later batch and the Excel export ask again: `pg_contact_order_list_allowed()` wants commerce, the contacts area and a contact group the contact is in; else 403.

## How are the rows read?
- `pg_contact_order_list_source()` (`includes/fn/contact_order_list.php`), a server list of the list table driver: 100 rows, the next ones as the list scrolls. Each batch names the contact in its parameters, so two tabs with two contacts do not mix.
- Printed whole, 4,834 orders made a page of 4.3 MB; now 255 KB. A batch by any sort takes 0.02 to 0.1 s on MariaDB 10.11 and MySQL 8.4, no index needed.
- The search finds what the cells show: the number or `#id`, the words of the pills, the amount with or without its currency's sign, the sign or code alone, the date. Not the relative time ("3 days ago") nor the hover text of the Paraşüt mark.
- Orders alike in the sorted value come newest first.

## What does the list show?
- `view_orders_for_contact.php` (Edit Contact › View Orders) lists the contact's rows of `orders` whose `status` is not `incomplete`: an open cart has no number and a zero total, and the contacts list's My Customers view leaves it out too (#5334).
- A Status column (sortable, code `status`) draws `pg_order_list_status_html()`, the Status cell of the orders list: the order pill, an amber Awaiting Payment pill and the Paraşüt mark.
- The row is read by `pg_order_contact_list_columns_sql()` (`includes/fn/order_list.php`): `status`, `payment_method`, `transaction_id`, `parasut_exported`, `parasut_invoice_id` and, when `pg_schema_has('orders', 'paid_at')`, `paid_at` and `gift_card_short`.
- Without `transaction_id` a card payment left pending at the service (a `pi_` id, `paid_at` 0) showed no Awaiting Payment pill here while the orders list showed it (fixed by the Customer report and contact orders bug hunt).
- The Total cell is `pg_order_list_amount_html($status, $row['total'], null, $row)`, the orders list's amount cell: a market's order prints in the currency it was charged in (the row reads `charged_currency`, `charged_rate` when `pg_order_charged_ready()`). Before the commerce bug hunt that fixed it, the cell wrote every total with the base symbol, so a EUR order of 50.00 read as 50,00 lira on a lira store.
- Test: `tests/view_orders_for_contact_test.php`.

Related: docs/memory/ui/contact-shared-form.md
