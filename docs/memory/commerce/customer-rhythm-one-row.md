---
name: customer-rhythm-one-row
description: Customer rhythm: a customer who orders without an e-mail address and gives one later has one row; how two old rows come together, what a move is that night, who reads the joined row
module: customer_rhythm_pass, customer_rhythm_report, customer_values
---

## A customer rings first and gives an address later: how many rows?
- One, by the Customers Report's rule (`customer-value-one-customer.md`): the contact's orders without an address join the address the contact gives; a later one without an address joins the address given last. Before (#19460, PR #19734), interval, stage and the products due came from half of the orders, and the older half could read Lost while the customer still bought.
- The rule is one function, `pg_customer_value_place()`: the report's walk, the rhythm pass and the products due all call it.

## What happens to the two rows a site already has?
- The next nightly pass brings them together (`pg_customer_rhythm_pass_fold()`): the row under the address stays, the one under `c<contact>` goes with the rows the pass did not write. A second and a third pass change nothing.
- The joining is no move: the stage is compared with the one yesterday would have had from all the orders (`pg_customer_rhythm_pass_whole()`), so nobody is told that a customer came back or was lost.
- The latest reminder of the two rows is kept (`reminded_at`, `held_back`, `came_back_order_id`), so the customer is not reminded twice.

## Who stays apart?
- One person with two addresses has a row for each. Two people who share an address have one row, as before.
- A customer who never gave an address stays under `c<contact>`.

## Who finds the joined row, and how?
- Audiences, group rules, the tell step and erase go by `contact_id`: the row names the contact of the latest order that names one.
- The contact's card and the API: `pg_customer_rhythm_contact_row()` goes by address, then `c<contact>`, then `contact_id`, and last by the address the contact's own latest order joined (a contact without an address whose orders joined a shared one).
- `pg_customer_rhythm_pass_gone()`: an order without an address never proves that an address is still there, so an address erased during a pass stays erased.
- The products due: `pg_customer_rhythm_customer_orders()` reads the orders with the address, and by contact only when the row counts more orders than carry the address.

## What does it cost?
- `orders.contact_id` has no index, so a read by contact scans the table: 53 ms at 50,000 orders, 270 ms at 200,000. The card of a contact with no row pays it once; the contact screen's order count already does.
- Sandbox, a quarter of the contacts first without an address: 50,000 orders 2.1 to 2.4 s (2.4 s before), 200,000 orders 8.7 to 9.3 s (9.1 s before), peak 64 and 81 MB in the joining night (63 and 77 MB before). The state keeps the packed orders, never the order rows.

Tests: `tests/customer_rhythm_one_row_test.php`.
