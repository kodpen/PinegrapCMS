---
name: erp-address-country-language
description: The country in an ERP address line (drawer, invoice, quote, purchase order, reconciliation PDFs) follows lang(); a document's language; who reads the stored name
---

## How is a country abroad named in an ERP address?
- `erp_address_locality()` (`includes/erp/accounts.php`) ends with `pg_geo_country_label_site()`: "10115 Berlin, Almanya" on a Turkish document. A name an administrator edited in Settings > Countries is printed as typed; the store's own country is left out.
- Read by the account's drawer, `account.locality` of the invoice template (quotes too), the purchase order and the reconciliation letter. The delivery note builds the same line with `erp_waybill_place_line()` (`erp-waybill-country-names.md`).
- Before (#17826) it ended with the stored English name: "Berlin, Germany" on every panel language.

## In which order does an ERP paper write an address?
- In the order of the address's own country: the seller's by the country typed in Site Settings (the store's when that text names none), the buyer's by the buyer's. `erp_address_lines()` and `erp_seller_lines()` (`includes/erp/accounts.php`) give the whole address line by line, the country last; the title stays above it. A country whose order is the papers' own, the United States among them, prints the same bytes as before (`commerce/address-in-country-order.md`).
- The built-in templates (invoice, purchase order, reconciliation letter, delivery note) repeat `seller.address_lines`, `account.address_lines` and `ship_to.address_lines` (`text`; `next` on every line but the first).
- A template a shop saved itself prints the street and `locality` under it: that place line follows the country's order, but a town written above the street (Hungary, Japan) needs `address_lines`. ERP Settings lists the placeholder.
- A delivery note has no field for the postcode, it stands behind the street; `erp_waybill_ship_to_lines()` sets it apart there and in the United States ("New York, NY 10001").
- An e-document is sent the address by its fields: no file of `includes/erp/edoc/` asks these functions.
- Letters the PDF font lacks (`core/pdf-letters-not-drawn.md`) stand as empty boxes in the right order; the warning reads `address_lines` too.

## Which language is an ERP document written in?
- The account's Document language, else the site's; an invoice made from an order speaks the order's (`erp-document-language.md`). The language is held around the whole drawing (`pg_tr_hold_language()`), so the labels and the country follow it alike: a line of text on a document never picks a language of its own.
- `account.country` in a template stays the two-letter code.

## What happens to documents already issued?
- The kept PDF of a sales invoice is served as it was made (`erp-document-archive.md`). Quotes, purchase orders and letters are drawn when opened, so they carry the new name at once.

## Who still reads the stored name?
- `erp_country_name()`: only `erp_edoc_parasut_country_name()`, for what Paraşüt is sent. A screen or a document never prints it.

Tests: `tests/erp_address_country_test.php`, `tests/erp_address_order_test.php`.

Related: docs/memory/commerce/country-names-display.md, docs/memory/erp/erp-account-country-rules.md
