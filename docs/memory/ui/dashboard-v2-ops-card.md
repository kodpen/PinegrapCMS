---
name: dashboard-v2-ops-card
description: The new dashboard's Operations Desk card (ops): three lanes from widget 9's helpers, the rows, gates and the late tone
---

## How does the Operations Desk card read widget 9? (#5031)
- `ops` draws three lanes, To ship (`dashboard-ops-ship-paid-only.md`), To refund, Out of stock: a count, a line under it, at most three rows (`PG_DASHBOARD_V2_OPS_ROWS`), a "more" link to the filtered list. An empty lane has no line under its count (#12590); "N running low" and "Not selling" stay.
- Counts are widget 9's helpers (`pg_dashboard_ops_shipping_summary()`, `pg_dashboard_ops_refund_summary()`, `pg_dashboard_ops_stock_counts()`), shared with the Next up card. Rows are the lane queries moved out of widget 9: `pg_dashboard_ops_shipments($limit)`, `pg_dashboard_ops_refund_list($limit)`, `pg_dashboard_ops_out_of_stock_list($limit)`; the widget calls them with 11, 10 and 8.
- Lanes keep the widget's gates: no ship lane without shipping, no refund lane before `orders.refund_status`. A row or count waiting over two days is `bad` (widget 9's red); a refund waits from its cancellation (`dashboard-operations-desk-hunt.md`).
- Under the To ship lane a quiet line names the orders from before its 30 days that still wait, in no count (`dashboard-older-waiting.md`).

Related: docs/memory/ui/dashboard-v2-shop-cards.md, docs/memory/ui/dashboard-operations-desk-hunt.md
