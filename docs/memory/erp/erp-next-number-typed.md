---
name: erp-next-number-typed
description: "The Next invoice number box in Site Settings › Accounting › Documents: a firm moving in mid-year keeps its own invoice numbers; when it locks, what it refuses, a first invoice at the same moment"
---

## How does a firm that moves in go on with its own invoice numbers? (#19551)
- Owner (2026-12-24): the next invoice number can be typed (poll 430). Reason: a firm that changes to Pinegrap in the middle of a year must not start again at 1.
- Site Settings › Accounting › Documents, "Next invoice number" under Invoice series. After invoice 147 elsewhere it enters 148; the line under the box shows the whole number the next invoice takes.
- "Next numbers of the other documents", folded at the card's foot, is the same box for sales returns, purchase returns, delivery notes, quotes, purchase orders, receipts and payments (`erp_next_number_kinds()`). Purchase invoices are not there: the number that counts is the supplier's. A receipt has no number column, so the last one is found by its id (`erp-receipt-numbers.md`).
- Code: `includes/erp/numbering_start.php`. No column holds the number: N is written into the `erp_document_series` row as `last_number` = N - 1, and `erp_next_number()` stays the only place that counts.

## When is it locked?
- Once a document holds a number in the series and the counter's year, cancelled ones included: for the year with yearly numbers, for good with continuous ones. The box is disabled and its line names the last number used.
- `disabled`, not `readonly`: every open settings box is readonly until it is clicked (the autofill latch), and the panel greys only a disabled one.
- A firm that has to start elsewhere after that saves a new invoice series; the box opens for it.

## What does it refuse?
- A number at or under one that stands on an e-document in this series (`gib_number`: a provider numbers the document itself, so an invoice of another series can carry it), naming it and the first free one. Only in the GİB shape, so never for continuous numbers.
- Letters, separators, 0, more than nine digits; a number without a series. Leading zeros are taken. An emptied box is 1.
- The refusal comes before the pane writes anything.

## What if the first invoice is saved at the same moment?
- The counter is read first, then the documents, both outside the transaction; then the counter is locked (`erp_series_row_lock()`) and must still hold what was read. An invoice in between has moved it: the setting is refused. An invoice that comes later waits and takes the typed number.
- The documents are not read inside the transaction: `erp_tx_begin()` reads first, and a plain read after the wait would still see the moment before the invoice.

## What if only another setting is saved, or the series too?
- The form carries what it drew (`erp_next_number_was_<kind>`: series, counter year, number). A number nobody changed writes nothing, so a screen left open across the first invoice still saves.
- A number typed earlier goes along to an unused series or shape chosen in a later save; a new year begins at 1.

## What is left?
- A document dated in an earlier year counts in that year's own row, which the box does not show. The box is for the current fiscal year in the `year` shape (`erp-fiscal-year-numbers.md`).
- The API and MCP do not set the series, so not the number either.

Tests: `tests/erp_next_number_typed_test.php`. Related: docs/memory/erp/erp-document-numbering.md, docs/memory/erp/erp-series-clash.md, docs/memory/erp/erp-start-mid-year-hunt.md
