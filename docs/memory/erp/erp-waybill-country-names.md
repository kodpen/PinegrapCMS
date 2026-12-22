---
name: erp-waybill-country-names
description: How a delivery note names countries: the form's Country select in the panel's language with the store's country first, the place line of the page, PDF and drawer, what still prints English
---

## How does the form list the countries?
- `erp_waybill_country_options($rows, $default_code)` (`includes/erp/waybill_form.php`): the options of the account card's select (`erp_account_form_country_options()`: translated, sorted by the shown name, " (CODE)" on a shared name) with the store's own country first and no empty choice. An empty country list leaves TR.
- The value is the code, `erp_waybills.ship_to_country` holds the code, and `erp_waybill_header_build()` finds a code from the stored `countries.name`: neither depends on the shown name.

## How do the page, the PDF and the drawer name a country?
- `erp_waybill_country_label($code)` (`includes/erp/waybills.php`): `pg_geo_country_label_site()`, '' for the store's own country. `erp_waybill_place_line($parts, $code)` puts it after `erp_address_locality()`: `edit_erp_waybill.php` and `ship_to.locality` / `account.locality` of the PDF. The drawer (`erp_drawer_waybill()`) calls the label alone.
- The PDF's country follows `lang()`, as its `label.*` words do. A kept PDF of an issued note stays as it was made.
- Before (#17668) the form, the page, the PDF and the drawer printed `countries.name`: "Germany" on a Spanish panel.

## What still prints the stored English name?
- `erp_address_locality()` with its country (`erp_country_name()`, `includes/erp/accounts.php`): the account's drawer, the PDFs of invoices, quotes, purchase orders and the reconciliation letter. `erp_country_name()` itself stays the stored name: Paraşüt is sent it (`erp_edoc_parasut_country_name()`).

Related: docs/memory/commerce/country-names-display.md, docs/memory/erp/erp-waybill-save-checks.md, docs/memory/erp/erp-account-country-rules.md
