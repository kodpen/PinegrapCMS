---
name: address-labels-by-country
description: Address labels that follow the country (İlçe and İl for Turkey, County and Postcode for the UK): pg_address_labels(), the render stamp in widgets, init_country() on classic pages
module: shipping
---

## What do the labels say?
- `pg_address_labels($country)` (pure, `includes/fn/shipping.php`): `District` / `Province` for Turkey (by code or name, `pg_ship_to_district_country_is_tr()`), `City` / `County` / `Postcode` for the United Kingdom, Jersey, Guernsey and the Isle of Man (`pg_address_country_is_gb()`, #23193, #23552), `City` / `State / Province` / `Zip Code` elsewhere.
- Owner decision 2026-11-01 (`workflow/decisions-made-product-16.md`): a Turkish address is asked as İl (state box) and İlçe (city box) in every form; the city box is what the account card, e-invoice, e-waybill, imports and carriers read as the district.
- `pg_address_label_words()`: per slot (`city`, `state`, `zip`) the Turkish, British and other words in the page's language and the default words (English and translated; `State` too).

## Which labels swap?
- Only a label holding a default word: `pg_address_label_key()` ignores asterisk, colon, case and spacing (none around a slash); `pg_address_label_swap()` keeps the spacing and asterisk around the words. A label a designer or a layout reworded ("İlçe/Semt", "Town") stays as it is.

## How do designer widgets do it?
- At render, `pg_address_labels_tree_stamp()` finds the label beside the city, state and postcode controls, writes the current country's words and stamps `data-pg-addr-label` (country control name), `-codes`, `-tr`, `-other`. `pg_ship_to_district_script()` swaps the label's first text node (its end space kept) when that country control changes (and on load).
- Express order: `_eo_fit_district_field()` stamps shipping and billing (country: the recipient's stored one, else `_eo_default_country()`); the server-drawn billing rows and per-recipient form use `pg_address_labels_html()`.
- Shipping address, billing information, affiliate sign-up, account profile and address book: `pg_sa_address_labels($tree, $prefix, $country)` before the fill and the state split; each prints the script.

- Account profile and address book: state text box plus pick list as in the other widgets; `pg_sa_state_list_fit()` adds the list to older trees, `pg_sa_state_pick()` matches a state stored as a name (`tests/account_state_list_test.php`).
- The editor's starters and canvas: `designer/address-labels-in-editor.md`.

## How do classic pages do it?
- The six `get_*.php` address pages append `pg_address_labels_init_props($city_id)` to their `software.init_country()` call: `city_id`, `address_labels` (TR codes, words). `software.address_labels()` (`frontend.src.js`, hand-patched in `frontend.min.js`) matches `label[for]` of the city, state text box and pick list, and swaps on each country change. Custom and generated layouts (`includes/templates/*.php`) need a `<label for>` on the city; the default markup got one where it had a bare `<td>`.

## What about the panel and ERP?
- ERP account card and delivery note keep their columns (card city = il, district = ilçe); only the city field's label says İl for Turkey (`erp_address_city_label_key()`, `data-label-tr` / `-other`, switched by each form's country script). The account card hides the state for Turkey.
- Verified shipping address (`includes/forms/verified_shipping_address_form.php`) has no country field: its labels follow the state pick list, with the Turkish states' ids as codes (`pg_address_labels_html(…, $codes)`) and the same script.

## Where is it tested?
- `tests/address_labels_panel_test.php`: the ERP key and forms, the verified address, layout 1005.
- `tests/address_united_kingdom_test.php`: the British words and the postcode's writing.
- `tests/address_labels_test.php`: labels by country, key and swap, tree stamp (own words kept), script, every place by source, init props.
