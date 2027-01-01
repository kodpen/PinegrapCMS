---
name: order-cancel-merged-contact
description: What a cancel, a refund or a restore does to the points, folder and membership days of an order that came with a contact merge (#24044), and how such an order is known
module: contact_merged_orders
---

## Does a cancel take back the rights of an order that came with a contact merge?
- Only what the account was given by that sale. Architect (2027-01-01): giving the rights at the merge would be new behaviour; a counter sale to a person without an account gives no points and no folder and leaves nothing waiting (`counter-sale-site-line-stages.md`).
- Before, the cancel read whose rights they are from the contact the order has now, so the customer lost points, folder days and membership days earned elsewhere, and a restore gave points the sale never gave.
- Points and folder: a counter sale that came with a merge takes nothing back and a restore gives nothing. It holds no folder open when another order is cancelled and dates no course (`pg_order_given_orders_sql()`, `pg_course_first_orders()`).
- A site order's points and folder go by its own account, which no merge changes: as before.

## And its membership days?
- Given to the merged contact. That contact's membership stayed at the merge: the days are in it and go back as before. The other one stayed: the days fell away; not taken, not given, not counted as days another order paid for. It cannot be told: not taken.
- Read from the merge line: `membership_from` names the contact whose end date stayed. The member number does not tell it: it may come from another contact (`core/contact-merge-member-id.md`). Merges one after another: each has to have kept it.
- An older line has no `membership_from`: a changed `member_id` or `expiration_date` says the joining membership stayed, the card on the delete line whose.
- The contact that stays loses its own membership when the merged one's runs longer. The days its own earlier orders sold, and those of orders an earlier merge brought, fell away with it: not taken, not given, not counted (`pg_contact_membership_dropped()`). Before, the cancel took them off the other membership.
- An order that stood cancelled at the merge (`cancelled_orders` of the merge line) had no days to lose: its restore gives them to the contact that stayed, a later cancel takes them. Before, the restore gave nothing.
- Two contacts with one end date: the kept contact's membership stays, so nothing is taken.

## How is such an order known?
- The `merge` line in the audit trail has `merged_orders` beside `merged_ids`: merged contact => its placed orders. No column. Carts are left out: what they give comes after the merge.
- A counter sale's own line of the trail says whom it gave its points and folder to and comes first (`counter-sale-rights-given.md`); the merge is asked for a sale without one, and for the membership days of every one.
- One reader: `pg_contact_merged_orders()` in `includes/fn/contact_merged_orders.php`, with `pg_order_came_with_merge($order_id)` for one order. The cancel, the refund of a return, the refund by lines, the restore and the cancel box ask it through `pg_order_folder_access_lines()`, `pg_order_membership_sold()` and `pg_credit_points_account()`.
- A line that waited for its payment or pre-order day and opened on a later day than the merge gave its folder and days to the contact that stayed: taken back. Opened on the day of the merge: not taken, unless the line that opened it is in the trail.

## Which merges are not known?
- One whose line names no orders (made before this), one past the trail's retention, one of more than 4,000 orders (`PG_CONTACT_MERGE_ORDERS_MAX`, the line's size limit), and one that stopped half way after the orders had moved: the cancel works as before, but for a counter sale with a line of its own. Nothing is written backwards.

Tests: `tests/order_cancel_merged_contact_test.php` (runs the real merge). A helper in a namespace of its own needs `tests/helpers/contact_merged_none.php`.

Related: docs/memory/commerce/order-cancel-membership-days.md, docs/memory/core/contact-merge-hunt.md
