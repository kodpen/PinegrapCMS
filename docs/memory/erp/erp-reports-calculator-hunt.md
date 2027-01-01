---
name: erp-reports-calculator-hunt
description: Bug hunt (2027-01-01, #24269) of every ERP report against a calculator over generated sales: what was fixed, read clean, differs on purpose, was left, how to repeat it
---

## What was the area?
- 2,880 sales with a fixed seed in a German shop, October to June: with and without tax inside, 0, 7 and 19 %, part units, 0.01 to a million, discounts, gift cards, USD, sets, returns, refunds. About 57,000 figures held against an own calculator, 4,200 more read over the API, the screens and the Excel files.

## What was fixed?
- The part a return gives back to a gift card or as store credit never came off: an order a card had paid kept its whole revenue (Profit card, Profitability, orders without an invoice in Profit and loss) and its tax in the VAT report's note (`erp-order-profit-rates-revenue.md`).
- A refund typed as an amount came off beside a credit its own return had not paid in full: 5.06 left of 713.98 (`erp-order-profit-returns.md`).
- Profitability and the margin on Edit Product shared an order discount over every line, a donation and a marketplace line without a discount too (`erp-order-profit-profitability.md`).
- Prices with tax inside: a refund by lines of goods and a gift card took too much off the goods (`erp-profit-gift-card.md`).
- A cent rounded in a small return read as a part of a set the buyer kept: 15.3 units counted as 15.1 (`erp_order_profit_returned_share()`).

## What read clean?
- Profit and loss by month, range, product and account, the cost of goods from the moves, goods lost with stock counts; VAT by rate, sales and purchases; order profit, Profitability by product; balances, statements, aging (a past day too), cash flow, exchange difference.
- Months = year, products = accounts = total, rates = total, December + January = the range over both; a return in full, in any number of parts, leaves nothing.
- The API, the panel's screens and the Excel and CSV files say the same.

## What differs on purpose?
- Goods lost: a product that tracks no stock is never lost; units of a set taken back cover the same product sold alone; a count expects goods sold and not sent yet on the shelf.
- Aging leaves the exchange difference of a part payment out until the invoice is closed.
- `GET /erp/dashboard`: `month.expenses` holds the tax, Profit and loss's `expenses` does not.
- A refund that names more lines than the return invoice credits takes no more beside it than it has more.

## What was left?
- Shipping of an order whose goods a discount takes whole was invoiced at 0 % (#24277, its own PR #24288).
- A product without a known cost can show a product cost of 0.01: the order's rounding rest goes by weight.
- Not tried: a marketplace order made by its own import, an exchange, goods sent again, a subscription, withholding and the second tax, a yen shop, an e-document, a refund the payment service makes, MySQL.

## How is it built again?
- A sandbox; a copy of `pinegrap/` and a database for each of four shops, run side by side; PHP from the command line under `libfaketime` with `FAKETIME_TIMESTAMP_FILE`, `SET timestamp` for the database, events in a queue by day.
- By the product: `pg_order_complete()`, `pg_local_order_complete()`, `erp_invoice_from_order()` / `_orders()`, `erp_invoice_draft_save()` and `_issue()`, `erp_invoice_return()`, `_cancel()`, `erp_post_receipt()`, `pg_return_create()`, `pg_return_staff_move()`, `pg_return_refund()`, `pg_order_refund_book()`.
- By hand: products, contacts, gift cards, the cart's rows (the tax by `pg_order_line_taxes()`), the delivery's dates. Such carts need `config_text` `shipping_sent_since` and `order_discount_donation_since`, and `countries.default_selected` names the shop's country.
- The calculator reads the journal of what was asked, works in fractions, and allows a cent for each rounded line.
