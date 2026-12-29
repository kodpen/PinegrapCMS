---
name: allotment-society-hunt
description: Bug hunt of an allotment society's year: 120 plots in a data table, their yearly invoices, the bank statement, late fee, key deposit, a holder who leaves and is erased
module: privacy_open_books
---

## What was walked?
- 120 made-up plots on a sandbox: a data table (area, holder, meter, formulas for lease, water and bill), an invoice for each, a bank statement of 61 lines, a key deposit, the late fee and an erasure. Turkish panel, base currency USD.

## What was fixed (#23035)?
- A table's formula was empty or wrong on a page in another language than the panel: `Area * 0,385` typed in Turkish was read with a decimal dot (`ws_calc_panel_marks()`, `workspace/workspace-calc-numbers.md`).
- An erasure said nothing of a balance the person owes or is owed; it now stands before the run with the account (`core/erasure-open-books.md`).
- `ROUND(3 * 2.675; 2)` gave 8.02 on PHP 8.4 and newer where the invoice line says 8.03 (`ws_calc_round()`).

## What came out right when run?
- The bill of all 120 plots equals the invoice's lines (area × 0.385 with a fine unit price, water with three decimals × 2.137, membership 18.50); invoices, table and account balances have one sum.
- The statement: every line got a suggestion and was recorded. Two plots in one payment and one plot in two parts end at nought, one paid too much keeps a credit; accounts plus till equal what was invoiced. A payment for a neighbour goes to the account of the payer it names.
- Key deposit: more than is held is refused; a part given back and the rest set against the invoice leave nothing held, and the lease's debt is untouched.
- Late fee: only on what is still owed after money on account; a second draft of the same account is not made while one is open.

## What was only read?
- The Data widget's rows, form, checks and limits; the privacy tables of data table rows; the reader of bank lines; the rows' owner after a hand-over (a row stays with whoever added it, known).

## What is decided or a missing feature?
- One invoice run over a table is made through the API or by an assistant; no screen does it. Unmatched money is not allocated by itself, so invoices stay "issued" while the balance is nought (`erp/erp-money-on-account.md`). An invoice number in a bank line is not read. A form is no secret ballot.

## What was left?
- The public page itself was not drawn in a browser. The meeting, its vote and the minutes (`designer/general-assembly-hunt.md`), the volunteers' hours (`core/volunteer-hours-hunt.md`) and a shared address (`core/family-shares-address-hunt.md`) were read as hunted before and not walked again.
- The sending of invoices, reminders and any e-document.

Related: docs/memory/commerce/association-dues-hunt.md, docs/memory/erp/erp-held-deposit.md
