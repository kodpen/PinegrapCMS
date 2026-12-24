---
name: erp-goods-bought-in-parts-hunt
description: Goods bought from a supplier that arrive in parts, from the order to the profit report (bug hunt, 2026-12-24, PR #19447): how it is entered, what was fixed, read clean, left
---

## How does a shop enter a delivery that comes in parts?
- One purchase order; each delivery is a purchase invoice draft made from it, for what has not come and is on no other draft (`erp-purchase-orders.md`). The supplier's price, tax and quantity are typed on the draft before it is issued.
- Wrong or broken pieces go back by a return of those lines. The order still reads them as received; they are ordered anew.
- Money paid too much stays on the account; the payment's own screen puts the rest on the next invoice.

## What did the hunt fix?
- An order sold before its goods were ever bought stayed Incomplete for ever, its profit the whole price: nothing on the order changes when a purchase gives the goods a cost. Issuing a purchase invoice now marks such orders (`erp_stock_incomplete_orders_mark()`, `includes/erp/stock.php`) and the hourly pass works them out. A profit already complete is left alone. Costs given any other way are found by the pass itself (`erp-order-profit-cost-came-later.md`).
- New purchase order from Minimum stock asked again for goods still to come on another order. `erp_stock_minimum_on_order()` (`includes/erp/stock_levels.php`) takes them off, at least 1 stays on the line, and a notice counts these products. Stock Planning did so already.
- The statement and the reconciliation letter named a purchase invoice by the store's number alone, which the supplier has never seen: now "PGFA2026000000004 (ABC-118)" (`erp_statement_supplier_numbers()`, `includes/erp/ledger.php`).
- A payment recorded without a description was an amount with nothing beside it on the letter: "Payment #12" (`erp_statement_money_words()`).
- Tests: `tests/erp_order_profit_goods_arrive_test.php`, `tests/erp_stock_minimum_on_order_test.php`, `tests/erp_statement_supplier_number_test.php`.

## What read clean (played on a sandbox, forty lines)?
- The second draft holds the lines that did not come and the rest of a line that came short; the order goes partial, then received.
- Net bought less returned equals the cost moves to the cent; the account's balance equals the open amounts, payables aging, cash forecast and letter; the VAT report takes the returned tax back.
- Two payments from two tills, the second too large: the invoice takes what is open, the rest is put on the second invoice.
- Profit and loss costs a sale made before the goods came at today's average, as estimated.

## What was left?
- #19470: goods owed to buyers who already wait go on sale with the rest of the delivery.
- #19471: another product picked on the draft's line counts as the ordered one received.
- Stock value drifts from the cost moves when a customer's return comes back at the cost of its sale after the average has moved: the average follows purchases only (`erp-stock-moves-and-cost.md`).

Related: docs/memory/erp/erp-supplier-invoice-wrong-after-payment.md, docs/memory/erp/erp-purchase-stock-count-hunt.md, docs/memory/erp/erp-order-profit-record.md
