---
name: invoice-title-by-country
description: The titles TAX INVOICE, ADJUSTMENT NOTE, CREDIT NOTE and TAX CREDIT NOTE (AE, AU, IN, SG, ZA; not NZ): what each tax office's own page says, its address and the day it was read
module: country_words
---

## Which document gets which title? (`pg_country_invoice_title()`)
- The Emirates, Australia, India, Singapore, South Africa: a sales invoice is "TAX INVOICE"; a return is "TAX CREDIT NOTE" in the Emirates, "ADJUSTMENT NOTE" in Australia, "CREDIT NOTE" in the others. Only when the document carries tax and the seller has a tax number; else, and in every other country, the usual title.

## What do the tax offices say? (read 2026-12-24)
- **India**, taxinformation.cbic.gov.in, CGST Act 2017 sections 31 and 34, CGST Rules 46, 49, 53: a registered person who supplies taxable goods issues a tax invoice; below 200 rupees they may leave it out, on conditions. Exempt goods, or a seller under the composition levy (section 10): a "bill of supply" instead. Goods returned: a credit note; rule 53(1A) asks for the "nature of the document" on it. Rule 46 prescribes no title. The condition "tax on the document" holds.
- **Singapore**, iras.gov.sg, "Invoicing Customers": the words "Tax Invoice" in a prominent place, for a GST-registered customer; a consumer may get a receipt; up to 1,000 dollars a simplified one ("Price payable includes GST"). None for zero-rated and exempt supplies. A credit note must carry its title only after a change of rate; printing it always is allowed.
- **South Africa**, sars.gov.za, "Tax Invoices" (page of 2021-03-11) and the VAT 404 Guide for Vendors, issue 15, 13.8.3: the words "Tax Invoice", "VAT Invoice" or "Invoice"; full above R5 000, abridged up to it, none needed up to R50. A credit note carries the words "credit note". A zero-rated supply needs a tax invoice too: our "INVOICE" there satisfies the words.
- **New Zealand**, ird.govt.nz/gst/tax-invoices-for-gst (page of 2024-11-27): since 2023-04-01 "taxable supply information" replaces the tax invoice and "supply correction information" the credit note. No title is asked; "tax invoice" may still be used. It keeps the usual title.
- **The Emirates** (read 2026-12-25), tax.gov.ae, guide VAT11 "Tax invoices": "The words 'tax invoice' clearly displayed". Articles 59 and 60 of the Executive Regulation (Cabinet Decision 52 of 2017) say it of a simplified one too and ask "Tax Credit Note" on a credit note; these two were read in a search extract of tax.gov.ae only.
- **Australia**: NOT read. ato.gov.au refused the request (403) on the pages tried. Search excerpts of its pages agree (only a seller registered for GST issues a tax invoice, on request above 82.50 dollars; an adjustment note after a change), but the row stays as written from general knowledge until somebody opens "Tax invoices" and ruling GSTR 2013/2.

## What was corrected?
- Nothing in the titles or their conditions: the four countries that could be read bear them out. No threshold is asked, because below each one the title is allowed, not forbidden.

## What about exempt goods in India?
- A bill of supply, or an invoice-cum-bill of supply, by the reason kept on the order's lines; it comes after the title above and replaces it: `papers-follow-the-tax-reason.md`.

Tests: `tests/country_words_test.php`.

Related: docs/memory/commerce/papers-follow-the-tax-reason.md, docs/memory/commerce/four-tax-countries-hunt.md
