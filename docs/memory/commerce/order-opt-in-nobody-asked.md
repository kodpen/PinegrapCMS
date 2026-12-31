---
name: order-opt-in-nobody-asked
description: What orders.opt_in (Opt-In on View Order) holds on an order whose buyer was not at a checkout: exchange, resend, renewal, counter sale, form fee, marketplace; the update step 11.0.466
module: order_follow, subscription_renewal, local_order
---

## What does orders.opt_in say on an order on which nobody was asked?
- Architect (2026-12-31): an exchange order, an order sent again and a renewal order carry the first order's answer, because the buyer gave it for that purchase; where the buyer's address has refused since, they say No. An order on which nobody is asked at all (a counter sale) says No, as a form fee's, a deposit's and a marketplace's order do.
- The column's default stays 1: it is what a cart's box starts with. So every writer of an `orders` row names the column; a row that leaves it out says Yes without a question.
