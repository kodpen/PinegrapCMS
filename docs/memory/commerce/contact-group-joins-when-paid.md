---
name: contact-group-joins-when-paid
description: A product's contact group is joined when the order is paid, where "Open when the order is paid" is on; off, with the order, and Edit Product and the offer say so
module: order_access_paid, order_group_left
---

## When does a buyer join a product's contact group?
- Where the product has "Open when the order is paid" on (`products.access_when_paid`): once, when the payment arrives. Paid at once or nothing to pay: with the order (PR #20566).
- With it off: with the order, as before. A gift card product with it off too: its card still waits, its group does not.
- A product that had the setting on and a group before 2026.11.0 follows the rule from the update on. A line sold before keeps the rule it was sold with.

## Where is it done?
- `pg_order_complete_lines()` leaves the group of a line that waits out (`pg_order_paid_access_group_waits()`); `pg_order_paid_access_line_open()` joins it, inside the line's claim. No other place joins one.
- A contact already in the group is not added again: a quantity of two, two lines with one group, a payment recorded twice join once.
- The setting changed while the order waits changes nothing for that order.

## Where does the shop read it?
- Edit Product shows "Open when the order is paid" for a product with a contact group alone too. With it off, "Add to Contact Group" says "This group is joined before the payment".
- An offer with "The customer is in the contact group" says the same under the group, when a product that is on sale puts its buyer there with the setting off (`_pg_offer_contact_groups()`, `before_payment`). A smart group never says it: its rule fills it, no product does.
- Before the column exists (files newer than the database) neither line is drawn.

## What does the buyer read about it?
- Nothing: the lines read for the receipt, My Account and View Order do not select the group. A line with a membership or a folder says what it said before.
- A group is no delivery either: joining one closes no customer's own cancel.

## What happens when the payment is taken back or the order is cancelled?
- An order that was never paid never joined. A cancelled one restored after its payment joins at the restore.
- A contact who joined stays in the group. `contacts_contact_groups_xref` keeps one row a contact and group, with no order and no second reason, and its `source` is left at its default by the products' door, forms and staff alike: nobody can tell what else keeps the contact there, so the software takes nobody out; staff do.

## How do staff hear of it?
- View Order of a cancelled order, or of one whose recorded payment was taken back and is still owed: "The buyer is still in the contact group X, which a product of this order joins.", one for each group (`includes/fn/order_group_left.php`). It goes once the contact is out.
- "Take out of the group" beside it: only for staff who may edit that group and the contact, asked again when pressed.
- Another paid order of the contact that joins the group is named beside the button. A bundle joins its own group, never a part's.
- The notices after a cancel (View Order, Orders, a Workspace card) and after a payment is taken back carry the sentence too.
- A payment taken back is kept as a `config_text` row `order_payment_taken_back_<order id>` (a counter sale's undone receipt: `order_payment_undone_<order id>`); one taken back before this was kept is told only once the order is cancelled.

## How is it checked?
- `tests/order_access_paid_test.php` (`…_contact_group`, `…_contact_group_is_said`) over `tests/helpers/order_access_paid_run.php`.
- `tests/order_group_left_test.php`: who is told, the button, the notices.

Related: docs/memory/commerce/access-opens-when-paid.md, docs/memory/commerce/offer-group-condition.md, docs/memory/commerce/product-access-grants-hunt.md
