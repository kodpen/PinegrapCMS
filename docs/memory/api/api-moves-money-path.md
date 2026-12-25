---
name: api-moves-money-path
description: 'moves_money_path' => true: a route moving money on one path (ERP till, an order cancel that voids the payment); over MCP a sign-in connection gets 403 moves_money_closed there
---

## What does `'moves_money_path' => true` mean?
- The per-path form of `'moves_money'` (`api-plugin-scopes.md`): the route moves money only on one path, so it stays a tool, resource and compact-list entry of every caller, a connection by sign-in included.
- Its handler asks a gate at the point where money would move, before its other checks and before `api_dry_run_stop()`: `erp_api_till_path_gate($field)` for a till, `api_orders_cancel_money_gate($id)` (`includes/api/resources/orders.php`) for an order cancel. Nothing is written when it refuses, a dry run included.

## Which routes carry it?
- `erp.expenses.create`: only with `cash_account_id` (an expense paid as it is recorded). Recording one left to pay stays open.
- `erp.expenses.cancel`: only on a paid expense (its money goes back into the till). Cancelling an unpaid one stays open.
- `orders.update`: only a cancel that would void or refund the payment, what `pg_order_cancel_payment_plan()` answers `void` for with the site's auto refund on cancel (`ECOMMERCE_ORDER_CANCEL_AUTO_REFUND`) and the order's driver. An unpaid order, a payment no driver can void, one refunded already, auto refund off, the Restore, the status and the note stay open. Pure decision: `api_orders_cancel_money_refused()`.
- `orders.refund.record`: only `method` `store_credit` and `service`, the refund through the payment service (`api_order_refund_money_gate()`, `api-refund-through-service.md`); the manual record stays open (`api-order-payment-and-refund.md`).
- `orders.payment.record` and four ERP routes, for an order whose gift cards wait: `api-sign-in-app-makes-no-gift-card.md`.
- `tests/api_plugin_scopes_test.php` pins this list as it pins the marked one, checks neither is also marked as a whole, that each description names the sign-in rule, and where each handler asks the gate.

## Who is refused?
- `pg_mcp_money_closed()` / `pg_mcp_caller_money_closed()` (`includes/mcp/tools.php`): an OAuth connection over MCP (`mcp.php`, `mcp_compact.php`), the callers `pg_mcp_money_open()` closes the money tools to. The answer is `pg_mcp_money_closed_refusal()`: 403 `moves_money_closed`, the person does it in the site's panel.
- An application key and a team devices session keep both paths; the REST API (`integration.php`) is not touched, since `includes/mcp/tools.php` is not loaded there.

## Why?
- Architect (2026-12-11), issue #14996: only the till path is refused; the two routes stay tools of a connection by sign-in. The owner's rule (`workflow/decisions-made-product-202.md`) closes what moves money, not bookkeeping.
- Symptom before: a sign-in connection with the ERP write and ERP cash write rights could take money out of a till with `erp_expenses_create` and `cash_account_id`, and put it back with `erp_expenses_cancel`, though `erp_expenses_pay` was closed to it.
- Architect (2026-12-17), issue #15906: `orders.update` carries the mark and only the cancel that would refund is refused. Never a cancel without the refund for such a caller: the shop chose that a cancelled order is refunded, and one cancelled with the money kept would wait for a refund nobody was told to make.
- Symptom before (#15906): a sign-in connection with `orders:write` could refund an order through `orders_update` with `status: cancelled` on a site with auto refund on.
- Not changed: `orders_update`'s Restore; the gift cards an order's cancellation took come back with the order, nothing leaves the site.

Related: docs/memory/api/api-plugin-scopes.md, docs/memory/api/api-mcp-server.md, docs/memory/workflow/decisions-made-product-202.md
