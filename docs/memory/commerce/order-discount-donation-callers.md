---
name: order-discount-donation-callers
description: Every place that shares an order discount over the lines and does not yet leave a donation out (invoice, legal documents, exports, returns, commission), with what each does wrong
module: order_discount_donation
---

## Which places still share the discount over a donation?
"Run" was seen with 100.00 at 20%, a donation of 200.00 and a discount of 10.00 (tax 18.00, total 308.00); "read" is from the code only.
- `includes/erp/order_bridge.php`, `erp_order_lines()` (`erp_allocate()` over all lines). Run: shares 3.33 and 6.67, tax 19.33, total 309.33, so the total check before the invoice refuses it and the order cannot be invoiced.
- Everything built on `erp_order_lines()`. Read: the order's own invoice, `erp/order_refund.php` (refund by lines), `erp/profit.php` (profit report), `erp/api_documents.php` (API documents), `accounting_sync_xero.php` (Xero), `fn/parasut.php` (Paraşüt).
- `pg_order_line_charged_taxes()` with lines not marked. Run: tax 19.33. Its callers, read: `fn/order_list.php` `pg_order_export_line_tax()` (order export), `fn/tax_oss_report.php` `pg_oss_report_add()` (One-Stop Shop Report).
- `fn/order_list.php`, `pg_order_parasut_line_discounts()` (Paraşüt file export). Read.
- `fn/legal_documents.php`, `pg_legal_document_cart_order()`: `pg_order_charged_tax()` and `pg_order_charges_reachable()` with lines not marked. Read: the contract shown at the checkout has another tax than the page. It is a cart, so the marks stay whatever its `order_date`.
- `fn/returns.php`, `pg_return_refund_estimate()`: `round($discount * $base / $subtotal)`. Read: it would refund too little of a donation and too much of a product.
- `fn/order_completion.php`, `pg_order_commission()`: the discount over the whole subtotal. Read: a commissionable product beside a donation earns a little too much. `submit_order()` and the late completion in the same file both call it.

## Which places look alike and are right?
- `includes/payments/iyzico.php`, the basket: it spreads the amount asked over the lines for display; the total is the order's.
- `pg_order_charge_shares()`: shares the shipping and the surcharge, not a discount.
- A marketplace order's discount belongs to its own lines, which are no donations.

Related: docs/memory/commerce/order-discount-donation.md, docs/memory/erp/erp-discounted-order-vat.md
