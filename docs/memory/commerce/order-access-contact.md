---
name: order-access-contact
description: An order's rights are its buyer's (pg_order_rights_user_id()); whose membership an order renews: the contact of the account it went to, not the one made at checkout (pg_order_rights_contact_id())
module: order_completion
---

## Whose are an order's rights?
- An order's rights are its buyer's: one order is asked through `pg_order_rights_user_id($order)`, a list through `pg_order_rights_orders_sql($user_id)`, never `orders.user_id` itself. A row given without `type` and `contact_id` has them read by its `id`.
- A counter sale (`orders.type = 'local'`) belongs to one account, in a list as on its own page: `pg_order_rights_contact_user_id($contact_id)` names the account that holds the rights of a contact's counter sales, and both readers ask it.

## Which contact gets an order's membership?
- `pg_order_rights_contact_id($user_id, $contact_id)`: the contact of the order's account (`user.user_contact`, when it still exists), else the order's own. A renewal line and the reward goal both use it. A signed-in member's membership is read from that contact.
- `orders.contact_id` is not changed: the contact made at checkout keeps the order, its campaigns and the product's contact group.
- The membership contact group goes to the contact whose membership was renewed (`pg_order_membership_group_join()`), and to the others below.

## What was wrong before?
- A guest's order that auto-registration linked to an existing account kept the contact made at checkout. The days went there: the member paid, and the member pages stayed closed.

## Which other contacts does a renewal move?
- Every contact with the same member id whose end comes sooner. A lifetime one or a later end stays (`pg_order_membership_others_sql()`); a lifetime buyer makes all of them lifetime, as before.
- They go back into the membership contact group too, as the expiry job took them all out: `pg_order_membership_others_join()`, whose contacts `pg_order_membership_joining()` picks. Before, a late renewal put only the buyer back and the other stayed out of the group's pages and campaigns (#18499). Counter sales and subscription renewals run the same step.

Related: docs/memory/commerce/order-completion-account.md, docs/memory/commerce/order-completion-after-lines.md
