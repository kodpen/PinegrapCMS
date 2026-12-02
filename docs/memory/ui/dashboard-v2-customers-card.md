---
name: dashboard-v2-customers-card
description: New dashboard Customers card (DG8): Customers Report gate, stored summary only, 12-month tiles, first and returning orders as paired bars, waiting line before the first rebuild
module: customer_values
---

## Where is it?
- Card id `customers`, title "Customers", `bi-person-hearts`, category Ecommerce after Packing, width M, no period, no compare. Gallery line "Customers of the last 12 months, how many came back, first orders month by month", sketch `bars`, NEW. In no preset. Plan step DG8 of `dashboard-card-gallery`.
- `includes/dashboard/v2/cards/customers.php` (`pg_dashboard_v2_card_customers()`, pure `pg_dashboard_v2_customers_view()` and `pg_dashboard_v2_customers_waiting()`), renderer `pgDash.renderers.customers` in `assets/js/pg_dash_cards_shop.js`, styles `.pg-dash-cust-*` in `pg_dash.src.css` (`--pgd-*` only); the foot reuses `.pg-dash-found-foot`.

## Who is offered it?
- Gate `customers`, `pg_dashboard_v2_customers_gate()`: the Customers Report's access (`validate_ecommerce_report_access()`: role < 3, or a user with `manage_ecommerce_reports`), while commerce is on. The commerce right alone does not open it.

## What does it read?
- Only `pg_customer_value_summary()`, the stored row the general job writes (`commerce/customer-value-summary.md`); nothing is counted on the dashboard. `tiles['12']` and the twelve whole months of `pg_customer_value_period_months($summary, '12')` (the month it was worked out in is left out).
- No value, no name, no order number: the top lists are never read, so nothing of a person reaches the card.

## What does it show?
- Tiles, three to a row at every width (`.pg-dash-cust-figs`, as drawn): "Customers" (customers who ordered in the last twelve whole months), "Came back" (the share of them with two orders or more, `pg_customer_value_share()`, "–" with none), "First order" (first orders in those months: one a new customer).
- Under them a pair of bars a month, oldest first: first orders in `--pgd-chart-1`, returning orders in `--pgd-chart-2` at 60%, as the drawing pairs them; a key under them; each month names itself in the figure box ("Kas 2025: First order 12 · Came back 30"). The SVG's title lists every month.
- Foot: "New and returning, 12 months" (its title "As of …", the summary's moment) and "Customers Report" to `view_customer_report.php`. The drawing's "Customer report" is the screen's own name.
- Before the first rebuild: the report's own line, "The figures are being worked out from your orders: N of M orders read…" while a pass runs (`pg_customer_value_pass_read()`), else "…They appear here after the next run.", with the foot's link.

## What did DG8 fix on the dashboard?
- `.pg-dash-card-body` grows to fill its card (`flex: 1 1 auto`). Before, a card stretched to its row's height left its foot (`.pg-dash-found-foot`, `margin-top: auto`) in the middle with empty space under it; seen on the Customers card beside a taller neighbour, true of the DG6 and DG7 feet too.

## Tests?
- `tests/dashboard_v2_customers_markets_cards_test.php` (entry, gate, waiting line, view and its bound, no person); the id in `tests/dashboard_v2_cards_test.php`.

Related: docs/memory/ui/dashboard-v2-markets-card.md, docs/memory/commerce/customer-value-report.md
