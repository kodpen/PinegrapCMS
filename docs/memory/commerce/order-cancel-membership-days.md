---
name: order-cancel-membership-days
description: Membership days an order sold, taken back on cancel and on a refunded return, given again on restore (#17812, PR #18312); a membership with no end is never touched; the cancel box's line
module: order_membership_back
---

## What happens to the membership days of a cancelled order?
- `process_order_cancellation()` calls `pg_order_membership_take_back($order_id)` after the folder access; a return's refund and a refund by lines call it with their units (`order-refund-by-lines-gives-back.md`). Rule: `workflow/decisions-made-product-281.md`, the one of `order-cancel-folder-access.md`, whose pure functions it calls (`pg_order_folder_access_revoked()`, `_left()`, `_bought_until()`, `_held()`).
- The lines' days x units, less what refunded returns took, come off the end in calendar days (`pg_order_membership_back_plan()`, pure). An end that is today stays: the last day counts.
- Days other orders paid for stay: `pg_order_membership_bought_lines()` reads the live orders of every contact with the member id, by the contact each renewed (`order-access-contact.md`). A used-up January order cancelled in June leaves June's days. Days staff added stay as well.
- An end in the past closes the membership as an expiry does: the end is yesterday, or the last day the orders that stay gave when that is over too, the member id stays, the contact leaves the membership contact group at once (not a row a rule wrote, as `membership_job.php`).
- No end date: nothing is shortened or removed, whoever gave it. A membership that has already ended is left as it is.
- Contacts with the same member id and the same end moved together at the renewal and move back together; a later end or a lifetime one stays.
- The membership a reward goal gave (`pg_order_complete_rewards()`) is not days a line sold and stays.

## Which orders are left out?
- Marketplace orders: their import completes no lines, so they gave no days. Neither taken, counted nor given again.
- A walk-in sale without a contact.
- An order that came with a contact merge, when the other contact's membership stayed: `order-cancel-merged-contact.md`.
- A line whose recurring profile ended and expired the membership counts for nothing: not among the other orders, not in its own order's cancel or restore.

## What does a restore do?
- `pg_order_membership_give_again()`: each line's units still held go through `pg_order_complete_line_membership()`, from the end now or from today, and the contact joins the membership contact group, with every contact on its member id that has the same end (`pg_order_membership_joining()`; before, only the order's contact came back, though the cancel had taken a family's all out). A membership with no end gets nothing.
- No record says what a cancel took (no schema change). An order cancelled after its days ran out gets its days in full when restored. One cancelled before the update gets none: `order-cancelled-before-update.md`.
- What is taken back is read from the product as it is now: days changed after the sale change it.

## What does the cancel box say?
- One line, by the plan the cancel follows (`pg_order_membership_back()` writes nothing): the end now and the end after; "The membership this order sold ends now."; or, with no end date, "The member has no end date, so no membership days are taken back." No line when nothing changes.
- `view_order.php` puts it before the event places with `pg_order_membership_cancel_effects_with()`; the line is built in the module, not in `pg_order_cancel_effects()`.

## Which cancels go through it?
- All: the order screen, the list and its bulk cancel, the customer's own, the API, the Workspace, the unpaid transfer job and the marketplace sync call `process_order_cancellation()`. A refund of an amount on the order screen that is not the full amount names no line and takes nothing back, as for folder access.

## Tests?
- `tests/order_membership_back_test.php`.

Related: docs/memory/commerce/order-restore.md, docs/memory/commerce/order-cancel-box-effects.md, docs/memory/commerce/memberships-hunt.md
