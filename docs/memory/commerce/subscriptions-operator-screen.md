---
name: subscriptions-operator-screen
description: Operator Subscriptions screen (#3343): view_subscriptions.php list and filters, ?id= row page, pause/resume/cancel at period end through the shared move, operator named in the event
module: subscriptions_operator
---

## Where is it and who opens it?
- `view_subscriptions.php`, gated like `view_orders.php` (`validate_user()` + `validate_ecommerce_access()`), in the Orders menu row (10) after Cart quotes; the row lights for it (`output_menu()`). Module `includes/fn/subscriptions_operator.php`.
- The list: subscription, customer (billing name and e-mail of the first order, else the account's username), product, amount + currency, period, status, next charge (only for active/past_due/paused; a dash for a paused row whose day has passed), card last 4. Running rows (active/past_due/paused with a next charge) first by that charge, then every other row, newest first within each (`pg_subscription_operator_order_sql()`); at most 500 (a note says so). Ended rows keep `next_charge_at` and no longer sort first (#4029).
- Filters (GET, toolbar form): status, next-charge range (whole days, `next_to` inclusive, running rows with a next charge only; a held row, `next_charge_at` 0, is in no range, #14144), customer search on billing name/e-mail and account username/e-mail (`pg_subscription_operator_where()`; `pg_list_like_pattern()`, a typed `\` is plain, #5181).

## What does the row page show?
- `?id=`: the facts (customer, product, amount, period, status with failed attempts, next charge or "Runs until" for a cancelled row in a paid period, a dash for a row cancelled while past due (never charged, ended on the next run; `pg_subscription_operator_next_charge()`), card, driver, first order link, dates).
- Then renewal orders (orders named by its events other than the first order, linked to `view_order.php`, status words via `pg_subscription_operator_order_status_label()`) and the history (every event, newest first). Plain tables, their order is the meaning; on a phone they scroll inside their card (#18680).
- Order cells show `orders.order_number` (`pg_subscription_operator_order_cell()`, `#<id>` only without one), linked while the order exists, plain text once gone (history LEFT JOINs `orders`; First order reads `order_row` from the select since #14144).

## Which moves may staff make?
- Pause (active), resume (paused), cancel at period end (active, past_due, paused): `pg_subscription_operator_actions()` = the customer's actions without `update_card` (the customer's own). No cancel now, end, refund, price or period edit.
- The first move is the toolbar's primary slot, the others its secondary (a phone's head row holds one action, #14144). POST with the form token to the row page; `pg_subscription_operator_action($user, $id, $action)` checks with `pg_subscription_operator_refusal()` (the words of a refused move: past_due cannot pause, already paused, only a paused row resumes, cancelled/ended rows cannot change, other actions are not possible) and then `pg_subscription_store_move()`.
- `pg_subscription_store_move()` (`subscriptions_account.php`), shared by both paths: `pg_subscription_set_status()` (conditional on the status read, event `status_<to>`, the cancel mail), and on cancel the stored card forgotten unless another running line of the order uses it. A move lost to a concurrent one is refused with "changed meanwhile".
- The event's `detail` names the operator: `operator: <username or e-mail> (#<user id>)`, cut to 255 (`pg_subscription_operator_detail()`); the customer's own moves write `customer`.
- The history shows the detail through `pg_subscription_operator_event_detail()` (#3951): the operator line as "Staff: <name>", `customer` as "Customer", a `price_notice`'s `Y-m-d` in the panel's date format, other text as stored. Stored values never change.

## Tested?
- `tests/subscriptions_operator_test.php`: actions, refusals, events, card, gate, token, menu, filters, order, next charge, order cell, words.

Related: commerce/subscriptions-account.md, commerce/subscriptions.md, commerce/subscriptions-mails.md, commerce/subscriptions-decisions.md
