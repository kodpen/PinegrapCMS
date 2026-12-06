---
name: bug-hunt-areas-api-users
description: The bug hunt of the External API users resource (includes/api/resources/users.php, PR #13627): the four faults fixed and what read clean
---

## Which area did the hunt read?
- `includes/api/resources/users.php` (GET, POST, DELETE /users), its schema rows in `includes/api/schema.php`, the write functions it calls in `includes/fn/user_write.php`, and `tests/api_users_test.php`. 2026-12-05, PR #13627.

## What did it fix?
- An update through the API cleared the "Packing only" right: `pg_user_update()` writes `manage_packing` while the store is on and the row the API loads lacked it (`api_user_write_columns()`).
- Create linked a customer record that another account already held; now 409 `customer_taken`, as Create User refuses it.
- A stored start page deleted since refused every update with 422 `start_page_id`, even `{"disabled": true}`; now only a sent page is looked up.
- The update writes `disabled`, but the User never showed it; now `disabled` on every User.

## What read clean?
- The row rule (designer reaches roles above its own only), the role ceiling and own/administrator row refusals, the secret-free SELECT, the two-step state, the permission subset by modules on, the dry-run placement, the event payloads and the reward point balance kept unless sent.

## What was left?
- A Workspace sub-right sent without `manage_workspace` is stored 0 by `pg_user_permission_ws_sql()` and the answer shows false: the screen's own gate, no fault.
