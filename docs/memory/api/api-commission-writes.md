---
name: api-commission-writes
description: POST /commissions/{id} status (commissions:write) through the screen's write, its lost race and lock, GET /commissions/recurring-profiles, commission.status_changed
module: commission_list
---

## Where is a commission's status written?
- `pg_commission_status_save($id, $status, $user_id)` (`includes/fn/commission_list.php`): only a stored status (`pg_commission_posted_status()`), clears `status_before_cancel`, stamps the user and the time, announces `commission.status_changed` only when the status moved.
- It returns the status before, or `false`; the fourth parameter (by reference) says why: `status`, `not_found`, `referral`, `query` or `changed`. `edit_commission.php` and `api_commissions_update()` (`includes/api/resources/commissions.php`) both call it.
- Read, write and event run in one transaction with the row locked (`SELECT … FOR UPDATE`), so a second save waits and its event gets the later queue number; the UPDATE stays guarded on the status read for a MyISAM table, retried three times.
- `changed` (other saves kept moving the status): Edit Commission marks the Status field "This record changed meanwhile; reload it and try again."; the API answers 409 `commission_changed` (was "Query failed." and 500 `api_fail_server`). `not_found` there answers 404, the rest 500.
- A commission paid before the shop moved to another base currency is converted when it leaves Paid; the answer and the event carry the new amount (`commerce/commission-set-back-after-move.md`). `changed` is answered too while a move is opened and its base not written yet.
- Route `commissions.update`: `POST /commissions/{id}` (PATCH also accepted), scope `commissions:write`, `dry_run`, body `status` enum required. The handler re-reads and answers the `Commission` object.
- `commissions:write` is the group's write side, given in the commerce ceiling beside `commissions:read`: the screen and its edit open to the same people.

## What do the recurring profile routes answer?
- `GET /commissions/recurring-profiles` and `/{id}` (`commissions.recurring_profiles.*`, `commissions:read`), object `CommissionRecurringProfile`: the `recurring_commission_profiles` row, the order number (with `orders:read`: `api-record-numbers.md`), the affiliate's name and contact id (the screen's join, `commerce/commission-list-affiliate-join.md`).
- `commission_limit` is `number_of_commissions`, null for 0 (Unlimited on the screen); `disabled_by_cancel` false where the column is not there yet. `follows_renewals` is the screen's "Follows paid renewals" (`store_run`): one commission per paid renewal order, `commission_limit` not read; without it a client counted such a profile by the calendar.
- Filters `affiliate_code`, `enabled`, `order_id`, `updated_since`; cursor on (`last_modified_timestamp`, id) like `GET /commissions`. Read only: a profile is made by the checkout and switched on its own screen.
- The profile routes are declared before `commissions.get`; `{id}` matches digits only, so `recurring-profiles` never falls into it.

## Which events?
- `commission.status_changed`: id, reference_code, status, previous_status, affiliate_code, order_id (null for a recurring one without an order), order_number, amount. Not announced: the voiding by an order's cancellation and its restore (`commerce/order-cancel-commissions.md`), a new commission.

## Tested?
- `tests/api_commissions_test.php`: routes and scopes, the ceiling, the event payloads, the profile presenter and filters, the screens calling the shared functions. Not run against a database.

Related: docs/memory/api/api-affiliate-approve.md
