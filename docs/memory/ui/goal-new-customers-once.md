---
name: goal-new-customers-once
description: My goals, New customers: a customer who orders by phone without an e-mail address and gives one later is counted once, at the first order; why the live query groups twice, its measured time
---

## A customer orders by phone first and gives an address later: how often does New customers count them?
- Once, at their first order, by the Customers Report's rule (`commerce/customer-value-report.md`): a contact's orders without an address join the address the contact gives. Before (#19461) they were counted under the contact and again under the address.
- The older orders join the first address the contact gave (two at one moment: the lower order id). A later order without an address belongs to a customer already counted, so it changes nothing. A contact with a second address stays a customer for each; two contacts with one address are one; an order with neither is not counted.
- Which orders count is as before: status complete or exported, with a date. Every one of them tells an address, also one in another currency, because New customers counts that one's customer too.

## Where is it counted?
- Only in `pg_dashboard_v2_goal_sql()` (`includes/dashboard/v2/cards/goals.php`), case `customers`, through `pg_dashboard_v2_goal_raw()`: the card (a phone draws the same card), the bell line, whose figure is the card's, and the drawer's last six periods.

## Why is the query two groupings and no join?
- It is live, with nothing stored. The orders are grouped by address, then once more by contact for only the contacts with an order without an address, and the two lists are grouped into one. `orders` has no index on `contact_id`, so a join to each contact's first address compares two lists without an index.
- Measured on MariaDB 10.11 with 144,000 orders (115,200 counted) and 37,000 contacts: 0.9 s for any span, against 0.55 s for the query that counted twice.
- Tried and left: looking only at the span's own customers. 0.1 s for a day and 0.8 s for a month, but 1.7 s for a year, and the address index misses an address stored with a space before it.

Tests: `tests/goal_new_customers_test.php` (the query run on SQLite).

Related: docs/memory/ui/dashboard-v2-goal-metrics.md
