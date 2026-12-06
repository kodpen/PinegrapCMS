---
name: bug-hunt-areas-subscriptions-screen
description: The bug hunt of the operator Subscriptions screen (view_subscriptions.php, 2026-12-06, PR #14144): what it fixed, what was read clean
---

## Which area was hunted?
- The operator Subscriptions screen `view_subscriptions.php`: the list with its status and next-charge filters and customer search, and the `?id=` row page with its facts, history, renewal orders and the staff moves; the screen's functions in `includes/fn/subscriptions_operator.php`.
- Looked at: access without e-commerce rights, the CSRF check and a hand-posted move, moves on a status that forbids them, filter and search values in SQL, amounts in minor units and their currency, time zones, failed queries, escaping.

## What did the hunt's PR fix? (#14144)
- The next-charge range listed rows held for a renewal's outcome (`next_charge_at` 0, a dash in the column) under any "to" date: the range now needs a next charge (`pg_subscription_operator_where()`).
- The First order fact linked a deleted order to a View Order page that answered not found: it is plain text once the order is gone, as in the history (`order_row` in the select, `pg_subscription_operator_order_cell()`).

- On a phone (390 px) the row page's two moves overlapped and the second ran past the screen's edge: the toolbar's head row never wraps and holds one action. The first move is now the primary slot, the others the secondary slot (the tools row, which scrolls), drawn as `pg-button` (pause quiet, resume fill, cancel danger).

## What was read clean?
- Gate: `validate_user()` + `validate_ecommerce_access()` before the POST and before `?id=`, as `view_orders.php`; card data is only `card_last4`.
- Moves: `validate_token_field()` first; the row read again and checked by `pg_subscription_operator_refusal()` (held rows not paused), then the shared locked move; `not_found` back to the list.
- SQL: status whitelisted, dates checked with `checkdate()` and turned into integers with `mktime()` in the site zone (init sets PHP's zone), search through `e(pg_list_like_pattern())`, ids cast. A failed query is fatal in `pg_db_run()`, never an empty list.
- Output: every name, product, e-mail, driver, card, detail and status word through `h()`; amounts are integer hundredths divided by 100 with the row's currency, as My Account prints them.

## What was left?
- A currency without decimals (JPY) prints two zero decimals, as on My Account and View Order; a panel-wide money question, not this screen's.

Related: docs/memory/commerce/subscriptions-operator-screen.md, docs/memory/workflow/bug-hunt-areas-subscriptions-recurring.md
