---
name: erp-supplier-invoice-wrong-after-payment
description: A supplier's invoice found wrong after it was paid, followed from the order to the reports (bug hunt, 2026-12-23, PR #18843): how it is corrected, what was fixed, what read clean, what was left
---

## How is a supplier's invoice corrected once it was paid?
- An issued invoice is never edited. Pieces that never came go back by a return of those pieces. A wrong price or tax rate: the line goes back whole and is entered again on a new purchase invoice; a return cannot change a price or a rate.
- The payments stay allocated to the wrong invoice. To use them for the new one, open each payment, remove its allocation and allocate it again, or cancel it and enter it again.
- A payment on the wrong account is cancelled and entered again; one inside the closed period is not cancelled.

## What did the hunt fix?
- A foreign invoice paid in two parts and partly given back: with one payment cancelled the returns still covered it, it stayed paid, and the exchange difference of the money taken back stayed on the account (10 EUR owed read 8.50 USD instead of 11.00). `erp_fx_refresh_difference()`; `erp-receipt-corrections-and-gift-card.md`.
- A bank line whose payment was cancelled and entered on the right account was offered for recording again and counted twice (`erp-bank-statement-matching.md`).
- Cancelling a payment said "1 invoice(s) reopened" for an invoice that stayed paid; `erp_txn_reopened_ids()` counts only those that ask for money again, in the API's rehearsal too.
- A payment without a description had no link on the bank statement: it reads "Money out #12" now.

## What read clean (played on a sandbox)?
- The account's own currency balance after every step; returns in parts against the invoice's base value; the average cost and the cost of each piece given back.
- Two deliveries from one purchase order; a return does not lower "received", as its screen says: the pieces are ordered anew.
- The period lock on the payment; the till's ledger after a cancel and a second entry.

## What was left?
- #18854 and #18845: a move larger than the stock, and its cancel.
- Goods given back after some were sold and entered again: the return says the missing pieces, a stock count corrects them (`erp-stock-shortage-message.md`).
- The issues opened by this hunt: a supplier's refund at another rate, and a cent of VAT over returns in parts.

Related: docs/memory/erp/erp-fx-square-account.md (a supplier's refund at another rate), docs/memory/erp/erp-return-documents.md, docs/memory/erp/erp-invoice-cancel-and-open-amount.md
