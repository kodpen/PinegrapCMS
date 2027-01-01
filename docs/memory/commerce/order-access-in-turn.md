---
name: order-access-in-turn
description: Two orders of one person that give or take folder access or membership days at once do so one after the other (pg_order_access_in_turn()): who takes the lock, what it does not cover
module: order_completion, order_membership_back
---

## What happens when two orders of one person move their access at once?
- Each reads the last day, works out a new one and writes it in its own turn: `pg_order_access_in_turn('folder', <account>, …)` and `('member', <member id>, …)`. Each counts from what the other left, so the end is the one they give one after the other. Before, the days of one of two orders restored at once could be lost.
- The completion, the opening after a payment or a pre-order day, a cancel, a refund, a restore and the end of a recurring profile or a subscription all go through the five functions that take it: `pg_order_complete_line_folder_access()`, `pg_order_complete_line_membership()`, `pg_order_folder_access_take_back()`, `pg_order_folder_access_profile_ended()`, `pg_order_membership_take_back()`. Each has its work in a function ending in `_in_turn`, called by nothing else.
- New code that reads such an end and writes another one takes the same turn.

## Which lock is it?
- A lock by name for the account or the member id, 5 seconds; not had in time, the work runs as it did before. It is the innermost one: its work waits for no other lock by name.
- Points need none: their `UPDATE` is guarded by the balance.

## What is not covered?
- The opening after a payment or a pre-order day runs in a transaction: its new end is seen by others only once that is committed, a moment after the lock went.
- Staff who write an end by hand, and the days the reward goal gives.

Tests: `tests/order_access_in_turn_test.php`.

Related: docs/memory/commerce/order-cancel-access-ends.md, docs/memory/commerce/order-cancel-folder-access.md, docs/memory/commerce/order-cancel-membership-days.md
