---
name: erp-fiscal-year-periods
description: Which ERP periods follow the firm's fiscal year (report years, cash flow, letter and late fee start, assistants), what stays on the calendar year, and what an old link of a year shows
---

## Which periods follow "Fiscal year starts on"?
- The year choice of Profit and loss, Profitability and the expense list; "This year" and "Last year" of Cash flow; the name of a pack or report that covers one whole fiscal year.
- The start the reconciliation letter and the late payment fee propose when none is given, on the screens and over the API: the first day of the fiscal year the as-of day is in. A start that is typed or sent is used as it is.
- `this_year` and `last_year` of the assistants' `profit` and `cash_flow` reports. Site reports (sales, visitors) keep the calendar year: they are not the books.
- A firm on 1 January sees the same days, names and links as before.

## What keeps the calendar year?
- The VAT report, a tax period: its months, quarters and calendar years stay.
- Quarters stay calendar quarters in every report.

## How is a year written in a link?
- From 1 January: `year=2026`. From any other day: the first day of the year, `year=2026-04-06`. A value always means the same twelve months.
- After the day is changed, an old link opens the months it named, with their own dates or name, never the new year under the old name.

## How is a year named?
- "Year 2026" for the calendar year, "Year 2026-27" for a fiscal year that spans two (`erp_fiscal_year()`).

Related: docs/memory/erp/erp-fiscal-year-setting.md, docs/memory/erp/erp-profit-report.md, docs/memory/erp/erp-cashflow-report.md
