---
name: order-opt-in-nobody-asked
description: What orders.opt_in (Opt-In on View Order) holds where the buyer was not asked: exchange, resend, renewal, counter sale, form fee, marketplace, a site without a billing page; step 11.0.466
module: order_opt_in, order_follow, subscription_renewal, local_order
---

## What does orders.opt_in say on an order on which nobody was asked?
- Architect (2026-12-31): an exchange order, an order sent again and a renewal order carry the first order's answer, because the buyer gave it for that purchase; where the buyer's address has refused since, they say No. An order on which nobody is asked at all (a counter sale) says No, as a form fee's, a deposit's and a marketplace's order do.
- The column's default stays 1: it is what a cart's box starts with. So every writer of an `orders` row names the column; a row that leaves it out says Yes without a question.
- Which function: `pg_order_opt_in_carried($first_answer, $address)` in `includes/fn/order_opt_in.php`, asking `pg_marketing_address_refused()` (`core/refusal-outlives-contact.md`). A renewal asks for the address the order is written with. A cart completed as a counter sale is set to 0 when it is claimed.
- A person's own answer (`contacts.opt_in`, `consent_log`) is never written from an order made this way.

## What does an order sent from the order preview say where the site has no billing page?
- Architect (2026-12-31): what the billing page writes when it shows no box: Yes when the signed-in buyer's own contact is subscribed already, else No. Staff who act as the customer are asked no box either, so they never turn a No into a Yes.
- `submit_order()` writes it (`pg_order_opt_in_unasked_write()`) where it lets such an order through with `billing_complete` 0, before the buyer leaves for a payment page. An order whose billing was completed keeps the answer given there.
- Only the order's column is written; the contact and the consent log stay as they are.
- The storefront API's confirm without `opt_in` writes the same (`pg_order_placing_contact()`).
- Which function: `pg_order_opt_in_answered($box, $ticked)`, the one rule of the billing page, Express Order and this path; `$box` is `pg_consent_checkout_box()`'s value.
- Earlier orders of this kind are left as they are: nothing tells them from an order whose buyer was asked.

## What did the update do with earlier orders (step 11.0.466)?
- `upgrade_2026_11_0_order_opt_in()` turns a yes into a no by the same rule: counter sales; orders with `follows_order_id`; renewals, found by `subscription_events` of kind `renewed`. It never turns a no into a yes, and leaves an order placed at a checkout, and one whose first order is gone.
- A refusal that stands on the day of the update counts, also one given after the order.
- A first order may itself be a renewal or an exchange, so the no is handed on in rounds until one changes nothing.
- It reads 5,000 ids at a time by primary key (`subscription_events.order_id` has no index) and asks each address once a part. The `config_text` row `order_opt_in` holds the place, `done` at the end; a rerun then reads nothing.
- Measured on MariaDB with 300,000 orders, of them 60,000 counter sales, 60,000 exchanges and 60,000 renewals: 18 seconds, no part over 0.8 (confirmed 1, 2026-12-31).

Tests: `tests/order_opt_in_nobody_asked_test.php` (every writer names the column; the step in SQLite: chains, pauses, a rerun).

Related: docs/memory/commerce/order-follow.md, docs/memory/commerce/subscriptions-renewal-keeps.md, docs/memory/core/opt-in-not-asked.md, docs/memory/api/mailchimp-sync-lists-and-orders.md
