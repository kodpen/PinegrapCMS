---
name: counter-sale-rights-given
description: Which account a counter sale gave its points and folder access to, or nobody: the rights_given line in the audit trail, its one reader, and what a cancel, a refund and a restore do by it (#24068)
module: order_rights_given
---

## Whose points and folder does a cancelled counter sale take back?
- The account the sale gave them to, and nobody's when it gave them to nobody: a contact without an account at the sale keeps what the account linked to it later earned or was given elsewhere (the Membership Entrance page by the member number, Edit User). A restore, a return's refund, a refund by lines and the cancel box follow the same answer.
- Before, they were taken from the account the contact had on the day of the cancel, and a restore gave it what the sale never gave.
- Membership days were given to the contact, so they go back as before; after a merge by `order-cancel-merged-contact.md`.
- Such a sale holds no folder open when another order is cancelled, and dates no course.

## How is it known?
- The audit trail. Architect (2027-01-01): the fact is written at the sale, as one line of the trail; not as a row of `order_refunds` (that table is money and refunds, and a row of zero would be a new exception for every reader), and without a new column.
- Line: type `order`, action `rights_given` ("Points and access given"), `rights_user_id` (0 = nobody). `pg_local_order_complete()` writes it for a sale with reward points or a folder (`pg_local_order_gives_rights()`), a walk-in's too.
- A line that waited for its payment or its pre-order day gets a line of its own on the day it opens, with its order lines in `rights_lines`: the account its buyer has that day. Points are all given at the sale.

## Who reads it?
- `pg_order_rights_given($order_id)` in `includes/fn/order_rights_given.php`, loaded by `contact_merged_orders.php`. Folders: `pg_order_folder_access_lines()` leaves out what nobody was given and names `given_user_id` on the rest, `pg_order_lines_by_account()` groups by it. Points: `pg_credit_points_account()`. Lists: `pg_order_merged_out_sql()`.
- Whose order it is (who sees it, My Account, store credit for a refund) stays `pg_order_rights_user_id()`: the account the contact has now.

## When is it not known?
- A sale made before this, one past the trail's years, and a line that opened later without its own line: the contact's account of today counts, as before. Nothing is written backwards.
- The trail has no switch and no clearing button; its keep is 1 to 10 years, default 2, 0 for ever (`core/privacy-log-retention.md`). A line 364 days old stayed at 1 year and one of 367 days went; an erasure of a person leaves the line as it is. (confirmed 1, 2027-01-01)

## What is left?
- When the contact's account was replaced by another since the sale, a refund of lines or of a return takes the points from neither: `pg_credit_points_lines_refunded()` asks the account of now and `pg_credit_points_merged()` stops it. The cancel takes them from the right one.

Tests: `tests/order_cancel_merged_contact_test.php`.

Related: docs/memory/commerce/order-cancel-merged-contact.md, docs/memory/commerce/counter-sale-site-line-stages.md, docs/memory/commerce/order-access-contact.md
