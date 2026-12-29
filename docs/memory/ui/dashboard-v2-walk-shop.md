---
name: dashboard-v2-walk-shop
description: Logic walk of the dashboard's shop cards: the Sales line's Orders box counts complete or exported orders, shop links open a fresh orders list; open questions
---

## What was walked?
- Ecommerce Summary, Sales Map, Operations Desk, Orders, Offers, Exchange rates and the Pipeline card's Sales line, on a sandbox with orders, carts, refunds, parcels, offers and rates seeded; with ECOMMERCE on and off, as an administrator and as a role-3 user with the shop right but not the reports (`workflow/logic-walk.md`, PR #12536).

## What does the Sales line's Orders box count now?
- Complete or exported orders of every type placed in the period (`pg_dashboard_v2_pipeline_orders_sql()`), as the Ecommerce Summary card counts them; its average reads the same orders. Its link (`pg_dashboard_v2_pipeline_orders_url()`) opens the orders list fresh on the period with `status=complete_or_exported&type=any`.
- Symptom it fixed: the box counted every order but carts, so cancelled and counter orders made it say 20 where the Summary said 18 and the list it opened (online orders only) showed 17.

## Why does every shop link to the orders list carry reset=true?
- `view_orders.php` keeps its filters in the session. A link without `reset=true` inherits what the last link left: after Operations Desk's "All Orders" (unshipped), a Sales Map region opened 11 of İzmir's 12 orders and the Orders card's "See all" a list with three filters on.
- Now `pg_sales_map_orders_url()` (Sales Map card and screen, brief, old widget 1), the Orders card's "See all" (`pg_dashboard_v2_orders_url()`: `reset=true&status=placed&type=any`) and the Ecommerce Summary's list link for a person without the reports (`pg_dashboard_v2_shop_url()`: fresh, every type, the card's days) all start fresh.

## What was asked of the architect and not fixed?
- The Sales line's Carts box: its figure is every order started in the period (32), its link opens only the incomplete ones (12) with the list's own month, not the period.
- The Delivered box: its figure is parcels marked delivered in the period (2), its link opens the plain orders list (17), and its "refund request" flag counts cancelled orders still owed money, of any date.
- With the shop off, a stored Ecommerce preset keeps the "Sales line" title with only the Visits box.

Related: docs/memory/workflow/logic-walk.md, docs/memory/ui/dashboard-v2-overview.md
