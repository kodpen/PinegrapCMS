---
name: four-tax-countries-hunt
description: Bug hunt (2026-12-24, PR #20023) of a small shop in Canada, India, Australia and Switzerland: words that follow the store's country, what read clean, what waits
module: country_words
---

## What did the hunt follow?
- Four shops on a sandbox, each installed empty with the Store template: Canada (Quebec, 14.975 %), India (18 %), Australia (10 % beside goods without tax), Switzerland in German (8.1 and 2.6 %).
- For each: a web order, its receipt page, the ERP invoice and PDF, a counter sale in cash, a part return, the tax report. Figures added up everywhere, three-decimal rate included.

## Which words follow the store's country now? (`includes/fn/country_words.php`)
- The tax's name: `pg_country_tax_name()` (US "Sales tax", CA "Tax", AU, IN, NZ, SG "GST", JP "Consumption tax"; VAT elsewhere). A NEW site gets it in `config.erp_tax_name`; a running site's empty box still means VAT in the ERP.
- `pg_store_tax_word()`: the name in the settings, else the country's, else VAT. Shipped templates write it over their "VAT" when opened, and their sample numbers take the country's calling code wherever they stand, inside a mail's line too (`pg_design_template_for_store()`, `shipped-sample-phone-numbers.md`).
- The installer's line under the country asks the same name ("10% GST"), and `pg_install_region_tax_named()` writes it for a country with a region file and one without.
- The installer builds the checkout and order pages in the browser without the store's data: `pg_design_starter_for_store()` puts the words in when the layouts are handed in. The editor's own starters read `regionData.country_words` (`_sdTaxWord()`, `_sdTaxOfficeAsked()`).
- The Tax Office box is written into a new design only where `pg_vat_tax_boxes_offered()` (Turkey, EU); a design that has the box keeps it. Outside them the hint under the tax number no longer speaks of an EU VAT id.
- The invoice's title: AU, IN, SG, ZA print "TAX INVOICE", a return "ADJUSTMENT NOTE" (AU) or "CREDIT NOTE", when the document carries tax and the seller has a tax number (`pg_country_invoice_title()`).
- The order of an address is not here: order pages made from widgets print "H2X 1Y4 Montréal QC" where the panel prints "Montréal, QC H2X 1Y4"; PR #20062 cures it with one function for every place. The ERP's `erp_address_locality()` took India, New Zealand and Singapore meanwhile.

## What trap did the sandbox show?
- The installer reads the chosen template before the site's tables exist, and a failed query ends the installation. A connection says nothing: `data/config.php` may name an empty database. `pg_address_default_country()` answers '' while there is no `countries` table (`pg_schema_has()`, no query on a running site).

## What else was fixed?
- The return form promised a sum exact "to the kurus" in every country and language; the Accountant screen's heading said VAT whatever the tax's name.

## What read clean?
- The checkout's live totals by province, the split of shipping over two rates, paper size (Letter in Canada, A4 elsewhere), currency signs, the by-rate table of the tax report.

## What is proposed, not decided? (with the architect, 2026-12-24; none built)
- Two named taxes on an order (GST + QST): a second name and rate on the tax zone, kept on the order.
- Cash rounding at the till (0.05, 1.00): the ledger's `writeoff` kind could hold the difference.
- HSN code and place of supply on an Indian seller's invoice.
- Amounts grouped as 1,23,456.00 for an Indian store.
- A QR payment part on a Swiss store's invoice.
- States, then tax zones, of a new Canadian, Indian, Australian or Swiss site.
- Day-first dates on an English site outside the US (today the language decides).
- A running site without a tax name reads its country's word in place of VAT.

## What was not walked?
- The Canadian shop's French pages, a real mail server, the accountant's ZIP, the API by calls.

Tests: `tests/country_words_test.php`.

Related: docs/memory/commerce/tax-zones-hunt.md, docs/memory/erp/erp-tax-names-zones-and-second-tax.md, docs/memory/platform/install-region-built.md
