---
name: bug-hunt-areas-counter-sale
description: Third bug hunt of the counter sale (Create Order, add_order.php, includes/local_sale.php, includes/fn/local_order.php), 2026-12-08: two faults fixed in #14254, what was read clean
---

## What was the area?
- Area `counter-sale` of `bug-hunt-areas-15.md`: prices and tax in minor units, stock taken, "pay later", who may sell. After the first hunt (`bug-hunt-areas-local-order-screen.md`, #12615) and the second (`bug-hunt-areas-counter-sale-2.md`, #12722).

## What did it fix? (#14254 names each with file and line)
- A cart line kept the price its product had when it was scanned: a cart left open charged the old price after a price change, while the product search showed the new one (`commerce/counter-sale-base-currency.md`).
- A completion refused for a switched-off or deleted product said the lines "no longer fit the stock" (`commerce/counter-sale-cart-session.md`).

## What was read clean?
- Minor units: the line VAT per rate (`pg_local_order_lines()`, `pg_tax_by_rate()`), the order's subtotal, tax and total, the lines' `tax_total` and `tax_rate`, the invoice's total checked against the order's (`erp_invoice_from_order()`), `parseAmount()` and the received and split amounts sent as whole minor units.
- Stock: the add, a raise, the completion's units summed per product, the default location (`local_sale_product_stock()`) for a product row and a cart line alike, back orders.
- "Collect later": no receipt, the due date note, the next sale starting from cash.
- Who may sell: the JSON gate (`USER_MANAGE_ECOMMERCE`) and the page's (`validate_ecommerce_access()`), the token, the ERP right without the accountant's read-only right (`local_sale_can_erp()`), the cash right under it, the quick account.

## What is kept as it is?
- The counter applies no offer, quantity price or member's agreed price (`pg_erp_member_prices()` reads the signed-in visitor, here the operator); charging them at the till would be new behaviour.
- A product's minimum and maximum order quantity are not held at the till.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/workflow/bug-hunt-areas-counter-sale-2.md
