---
name: dashboard-v2-queue-card
description: The new dashboard's Next up card (queue): its sources and gates, where each count is read (Operations Desk helpers, ERP aging, the drafts folder), the row order, the actions
---

## Where does each row come from?
- `includes/dashboard/v2/cards/queue.php`: `pg_dashboard_v2_queue_counts()` reads one count per source behind its gate; `pg_dashboard_v2_queue_rows()` (pure, `tests/dashboard_v2_queue_test.php`) turns them into rows. Renderer `pgDash.renderers.queue` in `assets/js/pg_dash_cards_work.js`.
- Forms waiting for a reply (below), comments waiting, critical SEO, accessibility, overdue Workspace tasks, approvals (#4895): the tile figures' reads.
- Shop, behind the `shop` gate (widget 9's own): refunds waiting, orders not shipped (only with shipping on), products out of stock and running low. The counts are widget 9's: `pg_dashboard_ops_refund_summary()`, `pg_dashboard_ops_shipping_summary()` (its 30-day window, `pg_dashboard_ops_shipping_scope()`), `pg_dashboard_ops_stock_counts()` in `includes/dashboard/widgets/widget_9.php`, which the lanes call as well, so the card and the Operations Desk never disagree.
- Orders not shipped leave out an unpaid bank transfer, as the lane does (`dashboard-ops-ship-paid-only.md`).
- Accounting, for `ERP_ENABLED` and role < 3 or `manage_erp`: overdue sales invoices and open lines of opening balances (`pg_dashboard_v2_queue_overdue()`), the sum of the ERP dashboard's "Overdue receivables" card.
- Drafts ready, designers only (only they publish): pages in the drafts folder without a publish time still ahead (a scheduled draft goes on the site by itself). One draft is named and opens its editor; several open `view_system_styles.php`.
- Under the rows, quiet lines for the orders and submissions from before those windows (`dashboard-older-waiting.md`).

## In which order?
- Tone first (bad, warn, plain), the source order within a tone; a stable sort written by hand, since `usort()` keeps equal items in order only from PHP 8.0. At most `PG_DASHBOARD_V2_QUEUE_ROWS` (6) rows.
- A refund or an unshipped order is bad once the oldest has waited two days (widget 9's line), warn before: a refund from its cancellation (`waiting_since`), an order from its order date.

## Where do the actions lead?
- Refunds: the orders list on `refund_pending`, any type, from the oldest one waiting. Not shipped: the orders list's quick filter To ship over the lane's window. Out of stock: `view_products.php?filter=out_of_stock_products`. Overdue invoices: "Remind", `erp_invoices.php?filter=overdue&direction=sales`; with an opening line among them "Show", `erp_aging.php?direction=sales` (`erp/erp-opening-lines-overdue.md`).
- Forms: the row "N form submissions not answered in the last 24 hours", action "Reply". Count and link are one set: `pg_submitted_form_list_waiting()` counts what `view_submitted_forms.php` shows with `answered=no&recent=1`, every form, dates by submission (`ui/submitted-forms-answered-filter.md`).
- The Reply row is behind Submitted Forms' gate (`submitted_forms`: role < 3 or `manage_forms`), as the Form submissions card; a user counts only the folders they may edit. Before the form-reply hunt it sat behind the managers-only `forms` figure gate, so a user who manages forms never saw the row. The Pending forms tile counts what visitors sent in the 24 hours, answered or not (`greeting-forms-from-visitors.md`).
