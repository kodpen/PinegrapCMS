---
name: month-figures-hunt
description: Bug hunt of one month closed by a shop owner (2026-12-23): which places give the month's orders, revenue, tax and refunds, which orders and which day each counts, and why two places may differ
---

## Which question does this file answer?
- Why do two places give another figure for the same month: is it a fault, or does each count something else?
- It holds the orders list, the Order Report, the customer and shipping reports, the dashboard, the ERP's reports, the exports, the scheduled digest, the Site API and Pinegrap AI against one month of orders of every kind.

## Which month was read, and what was right?
- October 2026 on a Europe/Berlin shop: 13 completed orders, 1,448.66 as charged, 119.00 of it refunded (one return, one store credit refund), tax 223.66, an euro order at 1.25, a counter sale, a deposit, a cancelled order, orders at 23:50 on the last day and just after midnight.
- The same orders and sums in: the orders list, the Order Report, the Customers Report, the OSS report, `GET /reports/sales`, Pinegrap AI, the Ecommerce Summary; and in the ERP's Profit and loss, VAT report, Profitability, aging, cash flow, account statements, with their CSV and Excel files.
- Every period is cut in the site's zone. A single time on a screen is in the person's own zone, so an order of 23:50 may show the next day to someone further east: `ui/panel-times-user-time-zone.md`.

## What was wrong (PR #18661)?
- The Order Report dropped the range in its address on the first opening in a session and showed the last month instead: a link to a month opened another one. The default is now only the start; a real range in the address wins.
- The orders list's filtered total and the Order Report keep refunded money and did not say so. Both now print how much was refunded and what is left (`pg_order_list_refunded_note_html()`), and nothing when nothing was; Pinegrap AI's `sales` report is described the same way.
- "Total Sales Amount (Online)" on the orders list is of all time, beside figures of the period: its label is "Online, all time".
- The printed orders list named no period, because paper leaves the button bar out: a line only paper shows names it.
- Profitability's Units are the ones sold, Profit by product's quantity is less returns: the note under Profitability says so.

## What differs on purpose?
- Totals as charged (orders list, Order Report, sales API) against less refunds (Customers Report, the ERP's reports); the rest: `one-sale-same-figures-hunt.md`.

## What was left?
- A receipt of a euro invoice with the ERP's foreign currency switch off is posted in the base currency at the euro number: `bug` issue #18665, its files were held.
- Not read: tax-inclusive prices, a booking made through the calendar, the orders CSV (it marks orders as exported), the accountant's monthly pack, the digest e-mail.

Related: docs/memory/commerce/one-sale-same-figures-hunt.md, docs/memory/commerce/order-currency-base-sums.md, docs/memory/erp/erp-profit-report.md
