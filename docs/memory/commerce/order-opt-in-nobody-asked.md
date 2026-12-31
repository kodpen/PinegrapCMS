---
name: order-opt-in-nobody-asked
description: What orders.opt_in (Opt-In on View Order) holds on an order whose buyer was not at a checkout: exchange, resend, renewal, counter sale, form fee, marketplace; the update step 11.0.466
module: order_opt_in, order_follow, subscription_renewal, local_order
---

## What does orders.opt_in say on an order on which nobody was asked?
- Architect (2026-12-31): an exchange order, an order sent again and a renewal order carry the first order's answer, because the buyer gave it for that purchase; where the buyer's address has refused since, they say No. An order on which nobody is asked at all (a counter sale) says No, as a form fee's, a deposit's and a marketplace's order do.
- The column's default stays 1: it is what a cart's box starts with. So every writer of an `orders` row names the column; a row that leaves it out says Yes without a question.
- Which function: `pg_order_opt_in_carried($first_answer, $address)` in `includes/fn/order_opt_in.php`, asking `pg_marketing_address_refused()` (`core/refusal-outlives-contact.md`). A renewal asks for the address the order is written with. A cart completed as a counter sale is set to 0 when it is claimed.
- A person's own answer (`contacts.opt_in`, `consent_log`) is never written from an order made this way.

## What did the update do with earlier orders (step 11.0.466)?
- `upgrade_2026_11_0_order_opt_in()` turns a yes into a no by the same rule: counter sales; orders with `follows_order_id`; renewals, found by `subscription_events` of kind `renewed`. It never turns a no into a yes, and leaves an order placed at a checkout, and one whose first order is gone.
- A refusal that stands on the day of the update counts, also one given after the order.
- A first order may itself be a renewal or an exchange, so the no is handed on in rounds until one changes nothing.
- It reads 5,000 ids at a time by primary key (`subscription_events.order_id` has no index) and asks each address once a part. The `config_text` row `order_opt_in` holds the place, `done` at the end; a rerun then reads nothing.
- Measured on MariaDB with 300,000 orders, of them 60,000 counter sales, 60,000 exchanges and 60,000 renewals: 18 seconds, no part over 0.8 (confirmed 1, 2026-12-31).

Tests: `tests/order_opt_in_nobody_asked_test.php` (every writer names the column; the step in SQLite: chains, pauses, a rerun).

Related: docs/memory/commerce/order-follow.md, docs/memory/commerce/subscriptions-renewal-keeps.md, docs/memory/core/opt-in-not-asked.md, docs/memory/api/mailchimp-sync-lists-and-orders.md
