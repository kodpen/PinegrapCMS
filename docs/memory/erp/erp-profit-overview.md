---
name: erp-profit-overview
description: Start file of the ERP Profit and loss notes: what the report is, its rows in order, which file and note hold each, where a new row goes
---

## What is Profit and loss?
- A management view of a period in the base currency without VAT, `erp_profit.php`, read from what is stored each time it is opened: nothing is booked for it. One reader, `erp_profit_report()` in `includes/erp/profit.php`, answers the screen, the workbook, the dashboard and the API.

## Which note holds what?
- What counts as sales and cost, orders without an invoice, the margin: `erp-profit-report.md`; the rows, the workbook and By account: `erp-profit-report-rows.md`.
- Goods lost: `erp-profit-goods-lost.md`. Goods sent again at no price: `erp-profit-goods-sent-again.md`.
- The realised exchange difference: `erp-profit-exchange-difference.md`; a foreign invoice given back in parts: `erp-profit-report-returns-rest.md`.
- Lines that cost nothing: a donation `erp-profit-donation-cost.md`, a service or a digital product `erp-profit-service-without-cost.md`. A gift card is no sale: `erp-profit-gift-card.md`.
- What the bug hunt read clean: `erp-profit-hunt.md`.
- One order's own profit is another subject: `order-profit.md` and `erp-order-profit-*.md`.

## How is a new row added?
- Its reader is a file of its own beside `profit.php`; the figure joins `erp_profit_blank()` and `erp_profit_finish()`, and every reader of the report shows it, the API's `schema.php` with them, so the sum still adds up. Its note joins this list.

## Why do the top cards stack to 1536 px?
- "Income statement" and "By month" sit side by side only from `2xl` (`2xl:col-5` / `2xl:col-7`).
