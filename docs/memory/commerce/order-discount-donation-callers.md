---
name: order-discount-donation-callers
description: Every place that shares an order discount over the lines and how it leaves a donation out (invoice, legal documents, exports, returns, commission), and how a new place does it
module: order_discount_donation
---

## Which places share an order discount over the lines?
Each marks the donation lines and passes a placed order's lines through `pg_order_discount_order_lines()`, so an order from before the rule keeps the earlier sharing.
- `includes/erp/order_bridge.php`, `erp_order_lines()`: reads `product_selection_type` on the item rows. Built on it: the order's invoice, `erp/order_refund.php` (refund by lines), `erp/profit.php` and `erp/order_profit.php` (profit), `erp/api_documents.php` (API documents), `fn/accounting_sync_xero.php` (Xero), `fn/parasut.php` (Paraşüt), `fn/gift_card_sales.php` (gift card sales).
- `fn/order_export.php`, `pg_order_export_line_taxes()`, and `fn/order_list.php`, `pg_order_export_line_tax()` (order exports); `fn/tax_oss_report.php` (One-Stop Shop Report); `fn/tax_report.php` and `fn/tax_parts_order.php`, `pg_order_tax_lines_settled()` (tax report, tax by name).
- `fn/shipment_labels.php`, `pg_shipment_label_paid_items()`: the value declared on a parcel's label.
- `erp/profitability.php`, `erp_profitability_orders_discounted()` (Profitability, the margin on Edit Product).
- `edit_orders.php`, the Paraşüt file: a donation is left out of the weights given to `pg_order_parasut_line_discounts()`.
- `fn/legal_documents.php`, `pg_legal_document_cart_order()`: a cart, so the marks always stay, whatever its `order_date`.
- `fn/returns.php`, `pg_return_refund_estimate()` (also asked by `fn/returns_kept.php`, `fn/return_exchange_order.php`): a returned donation is given back whole.
- `fn/order_completion.php`, `pg_order_commission()`: the discount's share is worked out without the donations, whose commission stays whole. Its two callers mark the lines with `pg_order_mark_donations()`; the order is just being placed, so the moment is not asked.

## What goes wrong when a new query leaves the mark out?
- The query that feeds `erp_order_lines()` must select `products.selection_type AS product_selection_type`. Without it 100.00 at 20%, a donation of 200.00 and a discount of 10.00 come to 309.33 against the order's 308.00, and the total check refuses the invoice.

## Which places look alike and are right?
- `includes/payments/iyzico.php`, the basket: it spreads the amount asked over the lines for display; the total is the order's.
- `pg_order_charge_shares()`: shares the shipping and the surcharge, not a discount.
- A marketplace order's discount belongs to its own lines, which are no donations: `order-line-own-discount.md`. QuickBooks takes lines already built.

Related: docs/memory/commerce/order-discount-donation.md, docs/memory/erp/erp-discounted-order-vat.md
