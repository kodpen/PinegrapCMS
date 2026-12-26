---
name: my-account-lists-newest
description: My Account's order history, subscriptions and tickets list the newest 50 and say so when there are more: the sentences, values, flags, the note of a page saved before, how an older order is reached
module: my_account_newest
---

## What does My Account say when a list holds only the newest?
- Orders: "Showing the newest 50 of 180 orders. An older one opens from the link in its e-mail; if you no longer have it, please contact us." Subscriptions name the shop, tickets the link in the tickets e-mail. Each list has its own sentence, right above it; with 50 or fewer nothing is said.
- Before, each stopped at 50 without a word, and a customer took the list for complete.
- Values `__orders_note`, `__subscriptions_note`, `__tickets_note` (empty while everything is listed); flags `has_more_orders`, `has_more_subscriptions`, `has_more_tickets`.
- The orders of the sentence are complete and cancelled ones together, as the list. Tickets count orders that hold tickets, not tickets.

## Where is the rule?
- `includes/fn/my_account_newest.php`, shared with My Invoices (`erp/erp-my-invoices-count.md`): `pg_acct_newest_total()` counts only when the list is full (one query more a full list, none otherwise), `pg_acct_newest_note()` writes the sentence, `pg_acct_newest_place()` puts it into the tree. Loaded by the widgets that use it, not by `functions.php`.
- Measured (sandbox, MariaDB, 60 rows in each of the three lists): 325 queries before, 328 after; 154 with one row of each, before and after. Each count reads by a key (`user_id` with `contact_id`, `idx_user`), never the whole table. (confirmed 1, 2026-12-25)
- A new list of the customer with a limit uses these three, never its own.

## How does it reach a page saved before?
- A tree without the value gets the sentence as small text above the section, or above the box (table, list group) of an opened list; two lists of the same source (complete and cancelled orders of a converted page) get one each. The design templates place the closed sections and need nothing.
- A greeting or another widget part without the list gets nothing.

## What about the classic My Account page?
- It lists every complete, cancelled and incomplete order without a limit and has no subscriptions or tickets, so it says nothing.

## What was left?
- No list pages. A subscription that still charges and stands behind 50 newer ones is not on the page: the list is newest first, whatever the state.
- 50 rows of each list cost 171 queries more than one row: `pg_subscription_customer_rows()` asks for each subscription's last events and its price notice by itself.

Test: `tests/my_account_newest_test.php`.

Related: docs/memory/erp/erp-my-invoices-count.md, docs/memory/designer/account-order-open-blocks.md, docs/memory/commerce/event-tickets-page.md
