---
name: bug-hunt-areas-local-order-screen
description: Bug hunt of the counter sale screen (Create Order, add_order.php, includes/local_sale.php, local_order.php): five faults fixed in #12615, what was read clean
---

## What was the area?
- The counter sale screen (Create Order, `add_order.php`, `assets/js/add_order.js`) and what it calls: `includes/local_sale.php`, `includes/fn/local_order.php`, the cart writers it borrows (`initialize_order()`, `add_order_item()`), VAT per line and in total, the total, change for cash, split payment, completion (order, stock, invoice, receipt). Area `counter-sale` of `bug-hunt-areas-15.md`.

## What did it fix? (#12615 lists each with file and line)
- The cart followed the operator's own market or picked site currency: lines converted into that currency, charged under the base symbol (`commerce/counter-sale-base-currency.md`).
- A product that takes back orders was refused as out of stock (`commerce/counter-sale-back-orders.md`).
- The product search's "In stock" showed every location's total, the cart the default location's (`commerce/counter-sale-cart-session.md`).
- A total with kurus offered no chip for the round note just above it; Arrow Down in an emptied quantity box removed the line (`commerce/counter-sale-cash-and-add-quantity.md`).

## What was read clean?
- VAT: one rate rule with the site (`pg_order_line_tax_rate()`), the VAT per rate on the sum spread over the lines (`pg_tax_by_rate()`), the till's gross unit and line figures, the summary's rate rows.
- Money: integer kurus throughout; `received` and split parts parsed in the script (`parseAmount()`), checked again on the server (`local_sale_cash_short()`, `local_sale_split_parts()`); the script's separators and symbol match `local_sale_money()` with the ERP on and off.
- Completion: the conditional claim, the order number under its table lock and the claim given back when it fails, the lines' VAT and rate, the buyer's name, the dropped recipient, the line stages, the invoice and receipts, a warning never undoing a sale.
- The request queue in the script runs one action at a time, so answers never redraw out of order.

## What is kept as it is?
- A donation product enters the cart at 0, as `POST /orders` writes it (a stated rule in `orders_create.php`).
- + and - send the line's next absolute figure, so a request that arrives twice does no harm; two quick clicks before the redraw add one.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/workflow/bug-hunt-areas-15.md
