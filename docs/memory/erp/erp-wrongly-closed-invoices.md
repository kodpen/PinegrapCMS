---
name: erp-wrongly-closed-invoices
description: The warning row above the ERP invoice list for invoices closed with the same figure in the home currency before #18692: what counts, how one is put right by hand, what the period lock does to it
---

## How does a shop learn that an invoice was closed with money of another currency?
- Until #18692, with foreign currencies off, 95.20 USD closed an invoice of 95.20 EUR ([[erp-receipt-foreign-invoice-switch-off]]). The old records stay as they are: a correction by the software would write the missing money off as a loss (architect, 2026-12-23).
- Invoices (`erp_invoices.php`) shows one warning row above the list while there is such an invoice, with their number and how one is put right. "Show these invoices" opens the same list narrowed to them (`?closed=other_currency`). It only reads.

## Which invoices count?
- `erp_fx_same_figure_settlement($row)` (`includes/erp/fx.php`, pure) judges one allocation: a receipt's or payment's money in the home currency, an invoice in another one, and the figure taken off the invoice equal to its home value.
- An allocation that closed only a part of the invoice counts too: the figure is as wrong.
- Both currencies are read with `erp_fx_money_currency($row, false)`, whatever the switch says now: a row old versions wrote `TRY` at rate 1 is home money, on either side.
- A cancelled receipt and a gift card's credit do not count. An allocation taken off with Remove is gone, so it does not either.
- `erp_fx_same_figure_invoices()` is the one query, run at every opening of the list; `erp_fx_same_figure_summary()` turns its rows into the invoice ids and the earliest receipt's date.
- Its `STRAIGHT_JOIN` is deliberate: it starts from the few foreign invoices. MariaDB's own order started from the ledger and took 0.24 s at 100,000 invoices instead of 0.03 s.
- `tests/erp_invoices_closed_wrongly_test.php` holds the cases (#18749).

## How is one put right?
- By hand: cancel the receipt (or payment) on its screen, then record it again in the invoice's currency. The invoice is open in between.
- A receipt dated inside the period lock cannot be cancelled ([[erp-period-lock]]). The row then adds that the lock has to be moved back first, by whoever keeps the books (Accountant screen). Remove on the receipt is no way round it: the wrong money stays on the account, and a second receipt would count it twice.
- A cheque's receipt is not cancelled on its own screen; that screen leads to the cheque.

Related: docs/memory/erp/erp-receipt-corrections-and-gift-card.md, docs/memory/erp/erp-money-and-currency.md
