---
name: erp-receipt-numbers
description: "A receipt and a payment take a number from the document series (PGFR, PGFG): which till movements get one, when it is taken, old receipts without a number, where it is shown and searched"
---

## Which till movements take a number? (#20584)
- Owner (2026-12-25, poll 515): a receipt recorded in a till takes a number from the document series, so the paper a customer holds has a number the books know.
- Money received from an account (`doc_type = 'collection'`) and money given to one (`'payment'`), whoever wrote it: every row of `erp_post_receipt()`. Typed, automatic and its refund, counter sale, Payment Received for many orders, a bank statement line, the API, a cheque taken, given or passed on.
- None: a transfer between tills (a cheque collected or paid is one), an expense's payment (its document is the supplier's), a reversal (`'cancel'`). A till's opening figure is a column, not a movement.
- A cancelled receipt keeps its number. One from before the step has none, is called "#12" (`erp_receipt_name()`), and no step fills it in.
- Architect (2026-12-25): a bounced cheque's row gets none (`undoes_receipt`). It undoes a collection and pays nobody; a numbered payment receipt would say the customer was paid. The collection it undoes keeps its number.

## Which series?
- The invoice series + `R` (received) or `G` (given), or `ERP_RECEIPT_SERIES` / `ERP_PAYMENT_SERIES` in `config.php` (`erp_receipt_series()`). An invoice series of 10 letters from before the bound is cut to 9: money is recorded whatever the series is called.
- Columns `series`, `issue_year`, `full_number` of `erp_cash_transactions`. No `number` column and no index (architect, 2026-12-25): the count is `erp_document_series.last_number`. On 200,000 rows a search took 40 to 140 ms.

## When is it taken?
- In `erp_post_receipt()`, inside its transaction: after the till and the invoice are locked, before the account (`erp-lock-order.md`). An issued invoice locks in the same order, so the two cannot wait for each other. A refusal or a failed write gives the number back.
- `erp_receipt_number_prepare()` reads the number style before the transaction: a plain read inside it would fix what the later reads see.
- Two receipts at once: the second waits for the first commit. Eight processes writing receipts, payments, invoices and returns on two accounts: no refusal, hole or repeat.

## What do dates and settings do?
- A closed period refuses the receipt before a number is taken. One dated back takes the next number of its own date's year, so numbers do not follow the dates.
- The fiscal year and a changed number style work as for invoices (`erp-fiscal-year-numbers.md`, `erp-document-numbering.md`).
- The first number can be typed: "Next receipt number", "Next payment number" (`erp-next-number-typed.md`).

## Where is it shown and searched?
- Before the description, "PGFR2026000000012 · Rent" (`erp_receipt_line_text()`): Edit Till's Cash Book, the account's Statement on screen and paper, the account drawer, the reconciliation letter, My Invoices (all from `erp_account_statement()`).
- The receipt's own screen (heading), the Workspace's receipt tag and its search, ERP Export's receipts file (last column) and the Accountant pack's "Receipts and payments".
- API and MCP: `number` on a receipt and as a filter of `GET /erp/receipts`; the two receipt webhooks and the flow's start values.

## What can the printed receipt build on?
- `erp_receipt($id)` returns `full_number`, empty for an old one: its paper then says the date and the way of paying. `reversal_id` above 0: the paper keeps the number and says cancelled. A bounced cheque's paper says the cheque was returned unpaid, with the date.

Tests: `tests/erp_receipt_numbers_test.php`.

Related: docs/memory/erp/erp-document-numbering.md, docs/memory/erp/erp-lock-order.md, docs/memory/erp/erp-receipt-corrections-and-gift-card.md
