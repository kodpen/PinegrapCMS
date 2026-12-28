---
name: year-end-books-hunt
description: Bug hunt (2026-12-28, #22906) of one shop's December and first January days, every new part used together: which figures must agree, how, what was found, what is a difference by design
---

## Which figures were laid beside each other?
- One German shop, prices with tax inside, 16 orders: subscription (renewed, skipped, raised), exchange, set with a service, deposit, an amount on the customer's behalf, gift card sold and spent, part refund, USD order, bank statement, opening balance, exempt customer, a price of 0.0588. December locked, then ten days of January.
- Read together: Order Report, Tax Report, One-Stop Shop Report, VAT report, Profit and loss, Profitability, balances, tills, stock value, the Site API, the CSV exports, the accountant's workbook. Excel files of the lists were not opened.

## What was wrong?
- Tax Report and One-Stop Shop Report: a paid order cancelled later left its filed period until its refund was marked (`commerce/tax-report-orders.md`).
- The refund step of a cancelled order called a bank transfer or cash "the card payment" once the refund was marked by hand (`erp_order_flow_paid_by_card()`).
- `GET /erp/profitability`: the channels' orders were more than `orders` by those of gift cards alone.
- An order paid back whole kept 0.01 of profit when its return invoice held the goods alone. A stored row is put right when the order is worked out again.

## How do the figures explain each other?
- Orders with an invoice typed by hand = VAT report's sales. Profit and loss sales = that less gift cards sold and amounts on the customer's behalf.
- Tax Report's tax left = VAT report's sales tax less that of invoices without an order, as long as refund and return invoice stand in the same month.
- Stock value + cost of goods + goods refunded or returned and not said to be fit ("Not said yet" on Returns) = purchases. Units not said are in no loss line.
- Profitability differs from Profit and loss by the invoices without an order, and by day: an order on its own day, a return on the return's.

## Which differences are by design?
- `orders.tax` holds no tax of shipping when prices include tax; the Tax Report has a column for it.
- An exchange cancelled later changes the period it was made in (`commerce/tax-report-exchanges.md`); the page says so.
- A foreign order's parts are converted one by one: 43.85 + 17.60 beside a total of 61.46 is one cent of rounding.
- Money given back beyond the return invoice (the shipping) stands on the account as owed by the customer, and money less than it (a gift card's part) as owed to them.

## What did the lock and the new year do?
- Refused with the lock's date: a receipt, an expense, a transfer and the cancelling of a receipt dated in December. December's Profit and loss, VAT report, cash flow and `GET /reports/sales` were the same after January's refunds.
- Numbers begin again: PGF-2027-0001, PGFI-2027-0001, PGFR-2027-0001. An order placed on 31 December and paid in January gets January's invoice; an invoice in the lock is taken back by a return invoice of today.

Related: docs/memory/erp/erp-order-profit-returns.md, docs/memory/commerce/tax-report-orders.md, docs/memory/erp/erp-vat-report.md
