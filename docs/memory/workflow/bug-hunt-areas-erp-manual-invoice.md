---
name: bug-hunt-areas-erp-manual-invoice
description: The bug hunt of the ERP invoice typed in by hand (2026-12-05, PR #13671): four faults fixed in invoice_manual.php, what was read clean and what was left
---

## Which area was hunted?
- `includes/erp/invoice_manual.php`: the draft save, the issue (number, totals, VAT, withholding, second tax, currency and rate in minor units), the draft delete, the one-call create and the issued invoice's note; and the API's issue rehearsal in `includes/erp/api_documents.php`, which repeats the issue's refusals.

## What did PR #13671 fix?
- The e-document buyer check at issue read the draft's saved copy of the account, not the card the issue copies (`erp/erp-manual-invoice-issue-checks.md`).
- A draft opened from a delivery note could be switched to a purchase bill on its screen and issued.
- A draft in a currency taken off the ERP's list was issued; only the save asked.
- A purchase bill carrying the store's second tax was refused while an e-document provider was active, though only a sale goes to it (`erp/erp-tax-names-zones-and-second-tax.md`).

## What was read clean?
- The lines: empty rows skipped, price, quantity and rates bounded before any cast; the discounts and the VAT already work at the rate columns' three places (`erp_apply_rate()`, `erp_rate_vat()`), and the quantity at four, so the issue's rebuild from the stored rows gives the draft's figures.
- The issue: row locked, every refusal before `erp_next_number()`, header totals rebuilt from the lines, `AND status = 'draft'` on the update, the rate taken from the issue date when the draft has none, base figure bounds, credit limit after the series lock.
- Delete: locked, only a draft; the quote, the inbox entry and the purchase order read a deleted draft as gone; the repeat and the delivery note let go of it.
- Nested transactions in the one-call create and the draft screen: stock counts wait for the outer commit, and the invoice page they lead to applies them.

## What was left?
- A supplier's bill can be entered twice with the same supplier number for one account; nothing warns. A product question, not written up as a fault.
- An issue date in the future is taken and numbered in its own year; no decision covers it.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/erp/erp-manual-invoice-draft-issue.md
