---
name: erp-receipt-numbers
description: "A receipt and a payment take a number from the document series (PGFR, PGFG): which till movements get one, when it is taken, old receipts without a number, where it is shown and searched"
---

## Which till movements take a number?
- Owner (2026-12-25, poll 515): a receipt recorded in a till takes a number from the document series, so the paper a customer holds has a number the books know.
- Money received from an account (`doc_type = 'collection'`) and money given to one (`'payment'`), whoever wrote it: every row of `erp_post_receipt()`.
- Never a transfer between tills, an expense's payment (its document is the supplier's), a reversal (`'cancel'`) or a till's opening figure (a column, not a movement).
