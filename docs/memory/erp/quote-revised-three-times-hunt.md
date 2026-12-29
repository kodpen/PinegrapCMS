---
name: quote-revised-three-times-hunt
description: The bug hunt of one ERP sales quote from its template to its invoice (2026-12-23), revised three times on the way: five faults fixed, what read clean and what was left (PR #18999)
---

## Which story was walked?
- A EUR quote on a USD store, with a product line, a service line, a line discount, a second tax and a note: kept as a template, sent by link, changed twice and moved to another date, run out and opened again, saved by two people, signed on the link from two devices, invoiced, issued, part-paid. Then a refused quote, a copy, and one without a recorded rate.
- A quote has no discount on the whole and is never deleted: discounts stand on lines, and a quote is cancelled.

## What did the hunt fix? (#18999)
- The guest page and the read-only Edit Sales Quote printed the second tax inside "VAT": the customer signed "VAT €173.51" where the PDF and the invoice said €156.90 and €16.61. `erp_quote_tax_split()` and `tax2_rate` of `erp_quote_line_amounts()` give both pages the invoice's lines.
- A quote moved to another date kept the old day's exchange rate, as `manual`: `erp_quotes` has no source column, so the kept rate always read as typed. `erp_quote()` now adds `exchange_rate_source` and `exchange_rate_date` from `form_data` (`erp_quote_rate_origin()`).
- The quote's PDF named the quote's date as the day of the rate; it names the rate's own day.
- A quote saved before any rate was recorded printed "Exchange Rate 0.0000" and a home currency total of 0.00: `erp_document_rate_shown()` leaves both out.
- A copy, and the invoice draft, carried the id of a product deleted since, with an empty product box: `erp_quote_lines_known()` lets it go; the copy warns with the count.
- Pins: `tests/erp_quote_revised_test.php`.

## What was read clean?
- Tried: a stale tab's save is refused and keeps what was typed; a page opened before a change is not signed; the old link shows the quote as it stands, says when it ran out and works again after Open again; a second signature from another device reads the thanks alone.
- Tried: a renamed or disabled product leaves the quote's words and price; number, sum, currency and state agree on the list, the quote, the draft, the issued invoice, the account's balance after a part payment, the ERP dashboard, the VAT report and the API's quote object.
- Tried: a status button pressed over unsaved lines asks first (`ui/unsaved-changes-guard.md`).
- Only read: "Fill the lines" of the template, the e-mail with a new link, the API's PATCH, the expiry notice.

## What was left?
- The quote's Audit trail does not show its changes: issue #19004.
- A purchase order kept the old day's rate the same way: fixed, `erp-purchase-order-rate-source.md`.
- A second tax switched off after the quote was written: refused with the line and the rate since PR #22896 (`erp-tax-names-zones-and-second-tax.md`). Any other difference between the quote's total and the draft's is a warning that names both (#22889).
- The Invoices list printed both taxes under "VAT"; its heading names both when a listed invoice carries two (PR #22896).

Related: docs/memory/erp/erp-quotes.md, docs/memory/erp/erp-quotes-hunt.md, docs/memory/erp/erp-fx-rate-on-a-document.md
