---
name: left-out-install-notes-accounting
description: Update screen notes of accounting, cash and bank that 2026.11.0 left out because their feature was not there yet; the last step before the version is cut brings them back
---

## Which accounting notes were left out?
- The other areas' notes, why they were left out and who brings them back: `left-out-install-notes.md`. A new accounting note is added here. The text in English, by the PR of the job:
- #20387: "ERP: a receipt or a payment can be marked as a deposit that is to be given back; it then covers no open invoice."
- #21606: "ERP: on an account that holds a deposit in another currency, the deposit and the open invoices each have an exchange difference of their own. One written while both were open is taken back at the account's next movement, or on its Balance card."
- #20511: "ERP allocations of a closed period stay as they were filed. What is taken back or added later is dated the first open day."
- #20584: "Cash and Bank: a new receipt or payment takes a number of its own. Those recorded before the update stay without one."
- #20596: "ERP: unit prices and stock costs have room for more than two decimals. The prices already there are not changed."
- #20607: "Cash and Bank: a bank account can hold an account number in place of an IBAN, the bank's local code and its SWIFT code. A buyer who pays by transfer reads those that are filled in."
- #20636: "ERP: money paid on the customer's behalf can be marked on products, invoice lines and expenses. Nothing already there is marked."
- #20906: "Accounting: an invoice made from an order now names each of its taxes. The invoices you already have stay as they are."
- #21690: "Accounting: while a deposit is held, the reconciliation letter asks for the debt and for each deposit by itself. A letter template you saved tells both in its sentence but keeps its one reply row; reset it to get a reply for each."
- #21803: "Accounting: cancelling a return to a supplier brings the average cost back to where it stood before the return. For returns made before this update it is worked out as before."
- #20547: "Accounting: goods can be made from other goods: what goes in leaves the stock at its cost, and what comes out takes that cost. The stock moves you already have stay as they are."

Related: docs/memory/release/left-out-install-notes.md
