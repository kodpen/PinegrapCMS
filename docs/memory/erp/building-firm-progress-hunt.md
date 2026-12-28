---
name: building-firm-progress-hunt
description: Bug hunt (2026-12-25, #20678) of a building firm that renovates a school kitchen and invoices by progress, with withholding, a held-back part and a late payer: fixed, clean, left
---

## Which story was walked?
- A quote of forty lines (37.5 m², hours, lump sums, one group at 7.5 % off), its second version accepted and the first cancelled; 20 % paid first; invoices at 30, 55, 80 and 100 % of the work, each less what was billed before; 5 % held back on an invoice of its own due a year later; extra work on a small quote and an invoice naming both.
- A plumber's purchase order received in two bills with 4/10 of the VAT withheld, tiles for two jobs on one bill, expenses, a delivery note, a part return.
- July: one invoice late, one in part, one paid with another's amount; the year closed, the held-back part paid after it.
- Turkish settings (lira) and German ones (euro, a subcontractor's bill without VAT, § 13b); a job channel with defect photos and a guest's room.

## What was fixed (#20678)?
- Edit Sales Quote said that a quote billed in full came to more than its invoice, by the VAT withheld on it: `erp_quote_left_unbilled()` compares both before the withholding.
- With amounts in millions the PDF of a quote, an invoice and a purchase order broke the descriptions into a few letters and ran past the margin: `erp-document-template-css.md`.
- The customer's quote page was 40rem wide on every screen, so the line totals of such a quote stood outside it: 60rem, and the lines are stacked below 820 px, not 576.
- Edit Invoice left the minus of a long discount on a line of its own.

## What read clean?
- Net and VAT of the six invoices add up to the quote's to the cent, in lira and in euro; account, statement, aging on a past day, reconciliation letter and VAT report agree.
- Two bills of one order may differ from it by a hundredth: each rounds its own lines.
- Withholding on the order, the bills, the return and the VAT report; the discount and the price of the product line in the stock move.
- The lock refuses a receipt of the closed year and lets an invoice of that year be paid after it.
- A guest reads a record's kind, never its number or sum.

## What was left?
- A quote and a purchase order are offered to the account's Invoice e-mail address first, so the link to sign goes to the accounts department; the API states it so: issue #20699.
- The payment reminder and the reconciliation letter go to the main address, not the Invoice e-mail address: described so in `erp-account-contact-address.md`.
- Tiles laid on the job without being sold stay in stock until a count takes them out; 112.35 m² changes no count; what the average cost becomes when such a purchase is taken back: `erp-stock-part-taken-back-cost.md`.
- Not in the product: headings and sums for the groups of a quote, invoices by progress and a held-back part as such, a job's own result.
- Not walked: a real mail server, an e-document provider, a signature form for the handover (`designer/signature-fields-hunt.md`), the request form (`designer/kindergarten-enrolment-hunt.md`).

Tests: `tests/erp_building_firm_progress_test.php`, `tests/erp_document_long_lines_test.php`.

Related: docs/memory/erp/erp-quotes.md, docs/memory/erp/erp-vat-withholding.md, docs/memory/workspace/building-site-hunt.md
