---
name: erp-address-country-language
description: The country in an ERP address line (drawer, invoice, quote, purchase order, reconciliation PDFs) follows lang(); a document's language; who reads the stored name
---

## How is a country abroad named in an ERP address?
- `erp_address_locality()` (`includes/erp/accounts.php`) ends with `pg_geo_country_label_site()`: "10115 Berlin, Almanya" on a Turkish document. A name an administrator edited in Settings > Countries is printed as typed; the store's own country is left out.
- Read by the account's drawer, `account.locality` of the invoice template (quotes too), the purchase order and the reconciliation letter. The delivery note builds the same line with `erp_waybill_place_line()` (`erp-waybill-country-names.md`).
- Before (#17826) it ended with the stored English name: "Berlin, Germany" on every panel language.

## In which order does an ERP paper write an address?
- In the order of the address's own country: the seller's by the seller's country, the buyer's by the buyer's, through `pg_address_rows()`. A country whose order is the software's own prints as before. An e-document's payload keeps its own fields.

## Which language is an ERP document written in?
- The account's Document language, else the site's; an invoice made from an order speaks the order's (`erp-document-language.md`). The language is held around the whole drawing (`pg_tr_hold_language()`), so the labels and the country follow it alike: a line of text on a document never picks a language of its own.
- `account.country` in a template stays the two-letter code.

## What happens to documents already issued?
- The kept PDF of a sales invoice is served as it was made (`erp-document-archive.md`). Quotes, purchase orders and letters are drawn when opened, so they carry the new name at once.

## Who still reads the stored name?
- `erp_country_name()`: only `erp_edoc_parasut_country_name()`, for what Paraşüt is sent. A screen or a document never prints it.

Test: `tests/erp_address_country_test.php`.

Related: docs/memory/commerce/country-names-display.md, docs/memory/erp/erp-account-country-rules.md
