---
name: store-country-tax-number-doors
description: A shop outside Turkey at four doors that expected a Turkish number (#20611, PR #20632): the shipping method API, /create account, the designer's new checkout, the MERSİS box of the SMS settings
module: country_words, vat_checkout, sms_messages
---

## Which rule do these places follow?
- The store's country (`countries.default_selected`: `pg_erp_store_country()`, or `pg_address_default_country()` where a unit test runs without a database). Turkey keeps what it had; every other country, and a store that names none, takes the number as the firm prints it.

## What does the shipping method API take as carrier_tax_number?
- What the screen's box holds: `pg_carrier_number_max()` (11 in Turkey, elsewhere the column, 32) and `pg_carrier_number_clean()`. The route and the Workspace's card declare 32; `pg_carrier_number_refusal()` refuses in the handler, in the store's own width.
- The screen refuses nothing (its box types no further and the save drops other characters), so a character no number has is refused by the API alone, outside Turkey: a client would otherwise get 200 for a changed number. In Turkey the digits are kept as before.

## How does /create account find a tax number outside Turkey?
- `ws_command_account_tax_number($part, $country, $label)`, pure. A part that names itself (VAT, Tax ID, EIN, GSTIN, USt-IdNr., the reader's `erp_tax_id_label()` …) is one, kept without the word; so is a form no name and no phone has: a VAT id with its country's letters (`pg_vat_id_clean()`, GB, CHE, NO … MVA), the store's own EU form with a letter in it (B12345678 in Spain), a GSTIN, a CNPJ, an EIN (12-3456789) in the United States.
- Digits alone are the phone (4155550100, a British 123456789); in doubt a part stays in the name, which the card shows before Create.
- The strip's example is `ws_command_account_sample()`, a number the command reads back.

## How does the designer draw a new checkout's box?
- `regionData.country_words.tax_number` (`width`, `hint`) from `pg_country_words_editor_config()`, read by `_sdTaxNumberBox()`: express order, account profile and billing information. The hint is `pg_vat_tax_number_box_hint()`, which `_eo_fit_tax_number_field()` uses for the live page too. No config (the installer's starters) draws the digits box, and the page fits it.
- Saved pages are not changed; the live page fits them as before.

## When is the MERSİS box shown?
- In Turkey, or while a number is kept, so it can be read and cleared. The trade name alone is an identity: the message carries it and the type label, no empty number. The refusal of an empty identity names the MERSİS number in Turkey alone.

## Tests?
- `tests/store_country_tax_boxes_test.php` (a process per country), `tests/workspace_command_create_account_event_test.php`.

Related: docs/memory/erp/erp-account-country-rules.md, docs/memory/commerce/eu-vat-checkout.md, docs/memory/platform/sms-marketing-kind.md
