---
name: order-cancel-stock
description: Who puts a cancelled order's stock back and takes it again on restore: the cancel's $put_stock_back and its default, the callers, the API option, Paraşüt
module: stock_sales
---

## When does a cancel put the stock back?
- `process_order_cancellation()`'s sixth parameter `$put_stock_back`: null = put back unless the order has a tracking number (`_order_has_shipped()`); true / false force it. Rule: `pg_order_cancel_puts_stock_back()` (`includes/fn/stock_sales.php`).
- It runs after the guarded status UPDATE (once per order), before the refund and the mail, through `pg_order_stock_put_back()` (only what the sale took, recorded in `stock_returned`, `order-stock-taken.md`). The log gets "Order #N: stock put back: N units."; the result carries `stock_put_back` (units, 0 on every other answer).
- Owner (2026-12-02): asked in the order screen's cancel box; paths with no box take the default (`workflow/decisions-made-product-141.md`).

## Who calls it with what?
- `mp_order_cancel()` (a marketplace's own cancel): true, always; source `marketplace`, so the other marketplaces hear first. It has no put-back call of its own any more.
- Default (null): `cancel_order.php` (customer and row), the list's bulk cancel (`edit_orders.php`), the Workspace, `job.php`'s unpaid bank transfer cancel, the order screen's cancel and full-refund cancel (the screen's switch comes with CK3).
- API: `POST /orders/{id}` with `status: cancelled` takes an optional bool `put_stock_back` (schema row `orders.update`, so the MCP tool too); left out, the default.

## What does a restore do?
- `pg_order_restore_cancelled()` calls `pg_order_stock_take_again($order_id, 'panel')`: what the cancel put back, as far as the stock holds; logs `pg_order_restore_stock_line()` (taken, and units not in stock).

## How does Paraşüt read it?
- `parasut_order_took_stock()`: a cancelled order with `stock_returned` on a line or component holds no stock; older cancels read by `cancelled_by` (`erp/erp-parasut-product-card-opening-stock.md`).

Tests: `tests/stock_taken_test.php`, `tests/parasut_product_stock_test.php`.

Related: docs/memory/commerce/order-stock-taken.md, docs/memory/commerce/order-cancellation-flow.md
