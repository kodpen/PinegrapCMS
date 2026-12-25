---
name: erp-late-fee-left-out-days
description: ERP late payment fee: days before the period that no fee ever charged (a new fiscal year drops the past one) are named with their figure on the panel and in the API, and a link takes them in
---

## Which days does the offered fee count? (#19119)
- With no start named the fee counts from the first day of the fiscal year the as-of day is in, as the reconciliation letter's movements do (`erp_late_fee_default_from()`), and never before the day after the last day an issued fee invoice charged.
- Architect (2026-12-24): the default start stays; the days before it are said, not added. Nothing is charged that nobody pressed.

## What does the screen say about the days before?
- `erp_late_fee_left_out()` (pure, `includes/erp/late_fee.php`) gives the days before the period that no fee charged and what they would add: the fee from the first uncharged day less the offered fee, so the two figures add up to what the link shows.
- They start the day after the last day charged, or on the oldest due date among the invoices that earn a fee when no fee was ever charged. All days are counted at the rate set today: a rate is not kept per day.
- The fee panel on Edit Account and on Reconciliation Letter shows them in one line with the link "Count from {date}", also when the period itself has nothing to charge (an invoice paid late last December).
- Before: from 1 January the days of November and December dropped out of the figure without a word, and the next issued fee closed them for good (`late_fee_through`).

## How does the link reach the invoice draft?
- The link adds `late_fee_from=<Y-m-d>` to the screen's address; the letter's own `from` stays, so the letter does not change. `#late_fee` brings a phone back to the panel, which stands far below the account's fields there. `erp_late_fee_form()` posts it on to `add_erp_late_fee_invoice.php`, and a refusal comes back with it.
- The draft's line names the period it covers, its notes each invoice's days and fee.
- A start that is no calendar day (2026-02-31) counts as not given.

## What does the API say?
- `GET /erp/accounts/{id}/late-fee` answers `uncharged_from`, `uncharged_to` and `uncharged_total` (null, null and 0 when nothing is left out); `from=<uncharged_from>` takes the days in, there and on `POST …/late-fee-invoice`, whose dry run names the same three.

Related: docs/memory/erp/erp-late-fee.md, docs/memory/erp/erp-reconciliation-letter.md
