---
name: staff-who-is-customer-hunt
description: Bug hunt of a member of staff who also buys from the shop (2026-12-23): counter sales read as the cashier's own purchases, the readers fixed and what reads clean
---

## What happens when one person is both staff and customer?
- The panel user and the contact are two records joined by `user.user_contact`; the orders, points, memberships and subscriptions hang on the user, the campaign answers on the contact.

## Which column says who bought?
- A site order: `orders.user_id`. A counter sale (`orders.type = 'local'`): `user_id` is the cashier, the buyer is `contact_id`; a walk-in sale has no buyer. A till's unfinished cart carries the cashier's own `contact_id` too.
- Ask `pg_order_rights_user_id($order)`, or in SQL `pg_order_rights_orders_sql($user_id)`; `orders.user_id` alone makes every sale a cashier rang up their own purchase.

## What did that do? (#19091)
- Refund of a cancelled counter sale as store credit: the cashier got the gift card, for a walk-in sale too. Now the buyer's account, or refused.
- Tickets sold at the counter stood in the cashier's My Account, not the buyer's.
- Reviews: the cashier was a verified buyer of what they sold, the buyer was not.
- A moved event's notice went to the cashier's address.
- Referrals: the cashier's sales opened their code and made them no first-time friend.

## What still reads `orders.user_id`?
- MailChimp, the audience "Left a cart" and the dashboard's Orders card ask who bought (#19236, PR #20064): the buyer's purchase, no till cart, the contact's name or "Walk-in customer".
- Every other query of `orders` with a `user_id` was read then. In order: folder access, points, reviews, referrals, courses, tickets, subscriptions, legal documents, erasing a person, the Workspace. Read by `contact_id`, so never the cashier's: customer value and rhythm, the contact's journey, the audiences "bought".
- The dashboard's Carts half still names an open till cart by the cashier: it says who has it open.
- The decision mail of a return (`pg_return_mail_context()`) and the review request (`pg_review_request_start()`): no counter sale reaches them, as its return is written as received and it has no recipient to mark as shipped. If that changes, both must ask the account above.
- A till's own cart, the saved carts and what the panel shows as the cashier: they ask who placed it, and stay.

## What was read and is in order?
- The till and site checkout, points, offers per customer, staff left out of the visitor figures, the abandoned-order e-mail (`pg_abandoned_order_lines_sql()` leaves out the till).

Related: docs/memory/commerce/counter-sale-order-history.md, docs/memory/commerce/orders-table-columns.md, docs/memory/commerce/guest-becomes-member-hunt.md, docs/memory/core/person-records-merge-census-links.md
