---
name: order-contact-gone
description: Which contact an order gets when it becomes a sale after its contact was deleted: pg_order_contact_there(), who asks it, what is made, an erased person's order
module: order_contact_gone
---

## Which contact does an order get when its own was deleted?
- `pg_order_contact_there($order_id)` (`includes/fn/order_contact_gone.php`), the rule the checkout has for a cart: the contact of the buyer's account, else a new one from the order's billing details, never asked about mailings, which also becomes the contact of an account without one.
- The order keeps it, so a subscription's next renewal finds the same contact and makes no second one.
- A contact whose number became somebody else's after the order counts as gone (`contact-number-since.md`).
- A counter sale's `user_id` is who rang it up, so its account is not asked.
- An erased person's order, and a bill that names nobody, get none.

## Who asks it?
- A subscription's renewal order, a replacement or exchange order (`pg_order_follow_columns()`), a payment the service reports later (`pg_order_buyer_now()`), Restore Order.
- A new place that makes a sale of an older order asks it too.

## Why not leave the order as it is?
- Without a contact nobody can invoice it, and it leaves "Orders without an Invoice" without a word; that is why a contact with such an order is not deleted (`contact-delete-refusals.md`). These orders become sales after the deletion, when nothing refuses any more.

## What is `pg_order_buyer_now()`?
- For a payment that comes late: an account deleted meanwhile leaves a guest's order, the contact as above, and an erased person has no address to write to or to open an account for.

Tests: `tests/order_contact_gone_test.php`.

Related: docs/memory/core/contact-merge-open-things-hunt.md, docs/memory/commerce/payment-return-keeps-customer.md
