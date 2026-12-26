---
name: api-withdrawals
description: GET and POST /withdrawals: a buyer's statement of withdrawal read, recorded and answered over the Site API and MCP, its codes, the order.withdrawal events, what stays the order's own route
---

## How does a program read and answer a buyer's statement of withdrawal?
- `includes/api/resources/withdrawals.php`, loaded with its routes alone: `GET /withdrawals` (`status`, `order_id`, `modified_since`), `GET /withdrawals/{id}`, `POST /orders/{id}/withdrawals`, `POST /withdrawals/{id}` with `action` `open_return`, `mark_handled` or `refuse`. MCP and OpenAPI follow from the rows.
- It holds no rule of its own: `pg_withdrawal_check()`, `pg_withdrawal_create()` and the moves of `withdrawal_staff.php` ([[order-withdrawals]], [[withdrawal-panel]]).
- Scopes `orders:read` and `orders:write`, so a key without them never sees a name or an address. The writes stay open while Commerce is off and orders are still owed (`pg_shop_owed_writes()`).

## What does recording one do?
- `whole: true` or `items`, never both; without `name` and `email` the order's own. The receipt goes out, then staff are told. The answer is 201.
- The same statement within 60 seconds: 200 with the first one, no second receipt, bell or event.
- The statement's `user_id` stays 0: that column is the buyer's account, and an erasure of the application's owner would take the statement with it. The activity log names the application.
- 409 `withdrawals_off`, `order_not_withdrawable` (the message says why), `withdrawal_in_progress`, `withdrawals_too_often`.

## How does a caller know what can be done?
- One statement carries `period` and `moves`; a list has them null, as they read the order anew for each row.
- "Cancel the order" is no action here: `moves.cancel_order` names `orders.update`, `POST /orders/{id}` with `status` `cancelled`, and that call answers the statement.
- `open_return` without `ship_to_id` works while one delivery can be returned; without a carrier it takes the screen's suggestion. `done` says which return was opened and whether it was approved: a refused approval leaves the return, and `POST /returns/{id}` approves it.
- No money moves on these routes.

## What does a site answer that has not run its update?
- 503 `service_unavailable` on all four, never an empty list: that would read as "nobody withdrew". The function switched off refuses a new one only; those there are still read and answered.

## Which events are there?
- `order.withdrawal.received`, `.handled`, `.refused`, from `pg_withdrawal_announce()`: the first in `pg_withdrawal_tell_staff()`, the others in `pg_withdrawal_answer()`, so the page, the panel, the API and a cancelled order announce alike. `id` is the order's, `withdrawal_id` the statement's.
- The payload has no name, address or note: they are read with the statement. A flow can start on each of the three.

## What does it cost?
- The list is 5 queries whatever its length. The four rows add 26 KB to every API call (PHP 8.6, 2026-12-26).
- `api/schema.php` is read before the shop's modules on some paths: a row writes its `values` out and never calls a model's function; `tests/api_withdrawals_test.php` holds them to the model.

Tests: `tests/api_withdrawals_test.php` with `tests/helpers/api_withdrawals_run.php`; the shop they and the staff's tests share is `tests/helpers/withdrawal_staff_world.php`.

Related: docs/memory/commerce/withdrawal-panel.md, docs/memory/commerce/order-withdrawals.md, docs/memory/api/api-returns.md
