---
name: customer-value-one-customer
description: Customers Report: a customer who orders without an e-mail address and gives one later is counted once; which address such an order joins, two addresses, merged contacts
module: customer_values
---

## A customer rings first and gives an address later: one customer or two?
- One. Architect (2026-12-24): the contact's older orders count with the address, so repeat purchase, value per customer, cohorts and groups see one customer. Before, the orders without an address stayed under the contact and the later ones under the address: two customers with one order each.
- The cohort month and the first-time order are the first order of the joined customer.

## Which address does an order without one join?
- The orders before the contact's first address join that address. A later order without one joins the address the contact gave last.
- Only an order that counts in the base currency tells an address: a cancelled one, or a marketplace order in another unit, joins nothing.

## Who stays apart?
- A contact that gives two addresses over time is still one customer for each address: the address is the key, the contact only places an order that has none.
- Two contacts that share an address are one customer, with the orders of both that have no address.
- An order with neither address nor contact is not placed (`unplaced`).
- A merged contact: a merge moves the orders to the contact that stays, and the next rebuild reads them there.

## How does the walk do it?
- `pg_customer_value_add_rows()`: a contact's orders without an address wait under `c<contact>`; its first address takes them over, in the order they were placed (`_pg_customer_value_orders_join()`). The months are worked out at the end of the walk, as a joined customer's first order is known only then.
- With every order kept in the state (PR #19454; the walk alone, made-up rows, PHP 8.3): 120,000 orders 0.5 s, state 5.6 MB, peak 19 MB (12 MB before); 500,000 orders 2.1 s, 23 MB, 77 MB (47 MB before). No query was added.

## Which other figures still see two customers?
- Customer rhythm (#19460: `pg_customer_rhythm_pass_add_rows()`, and `pg_customer_rhythm_contact_due()`, which must follow the same rule) and the My goals metric New customers (#19461: `pg_dashboard_v2_goal_sql()`). In the goal, the same rule in SQL took 2.6 s instead of 0.7 s at 120,000 orders.
- Right already, as they go by the contact: contact group rules, the assistant's customer search, ERP Profit by account.

Tests: `tests/customer_values_test.php` (PR #19454).
