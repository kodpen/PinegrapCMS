---
name: erp-quarter-mysql8-trial
description: Trial of the ERP on MySQL 8.0 before the release (2026-12-26): one shop's quarter, every report added up against SQL; deposits held, what stood, the faults found, what was not tried
---

## What was walked, and on what?
- MySQL 8.0.46 and MariaDB 10.11.14 beside each other, PHP 8.6, the development code of 2026-12-26 (2026.11.0), base currency the lira, customers in lira, euros and yen. The same steps on both.
- One quarter by the screens and the API: opening balances, purchases and a return, orders, quote, delivery note, invoices, a sales return, receipts and payments, a cheque passed on, transfers between two currencies, a bank statement, expenses, a stock count, two stock places.
- Each result was read on the screen, in the rows and in what leaves the site (PDF, Excel, CSV, the accountant's pack, API, mail).

## What stood?
- Every sum equals plain SQL to the cent, in each currency, and both servers answer the same: VAT by month and rate, profit and loss, profitability, aging, cash flow, tills, account statements, reconciliation letters, stock value, ERP home.
- No statement of the software failed on MySQL where the record was read (`performance_schema.events_statements_summary_by_digest`, `sum_errors`): after the buying and selling, and over the lists, reports, rights and jobs. The bank statement, stock count and exports ran between two readings: only their results were checked. The logs hold no warning; the server's own are of `VALUES()` in `ON DUPLICATE KEY UPDATE`, which 8.0 still takes.
- MySQL's strict mode and group rule do not reach the software: each connection sets its `sql_mode`.
- The jobs, switched on: overdue reminders (to the shop and the customer), low stock, the accountant's month, repeats, stock plan, order profit.

## And a deposit that is to be given back (#20387)?
- One in lira (a part kept against an overdue invoice, the rest given back) and one in euros (given back whole), then both undone: account, tills, Statement and Aging right, the profit report untouched. The open version's upgrade steps ran twice on both servers.
- In at a rate of 45 and out at 50: ledger and profit right, the statement not (#21504).

## What about rights?
- 73 ERP addresses were opened as an ERP user without the money right, a read-only one, one with the money right, a user without the ERP and nobody: tills, receipts, cheques, bank statements and cash flow open for the money right alone, and the pack and the exports leave those sheets out. Forged posts of a receipt, transfer and till were refused.
- API: a key without the ERP scope gets 403 on all 95 ERP routes; a key with `erp:read` alone gets it on every `erp_cash` and every write route.

## How fast is it with a few thousand rows?
- 1,500 accounts, 5,000 invoices (10,000 lines), 4,000 receipts, 1,500 expenses, 5,000 stock movements: none of 43 screens passes 0.6 s on either server. MySQL is 0.01 to 0.04 s slower. The slowest: a till's whole book 0.59 s, the quarter's VAT report 0.44 s, Delivery Notes 0.32 s. Why: `erp-screens-speed-census.md`.

## How do the screens stand on a phone?
- 14 screens at 390 px, light and dark, Turkish and English: none scrolls sideways, no text under 4.5:1 but the day in the calendar icon, no script error, nothing untranslated.

## What was found?
- #21504: a foreign currency deposit given back at another rate leaves its exchange difference in "without the deposits" and in the credit limit.
- Looks only: #21486 (a dot in a receipt's Allocate boxes on a comma site; mended in its own PR), #21505 (the heading row counted in a bank statement's "Lines").

## What was not tried?
- MySQL 8.4, an update from an older version on MySQL, PHP 7.1 with MySQL.
- Real e-document, bank, exchange rate and mail accounts.
- Wages (no such part yet) and made products (#20547).
- Returns, struck prices, fees and renewals of a shop: a trial of their own (#21430).

Related: `importer-quarter-hunt.md`, `erp-long-lists-hunt.md`
