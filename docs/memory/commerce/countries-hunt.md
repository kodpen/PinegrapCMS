---
name: countries-hunt
description: Bug hunt of the Countries list (All Countries, Create / Edit Country, the states screens) and where a country is read elsewhere (2026-12-18): what was fixed, what read clean, what was left
---

## Which area was hunted?
- All Countries and its quick edit, Create / Edit Country, All States and its quick edit, Create / Edit State, their write path (`includes/fn/store_regions.php`), and where checkout, the address forms and the order screens read a country's code, name, zip rule, default switch and extra delivery days.

## What did the hunt's PR fix? (#16256)
- The delivery estimate (`shipping.php`, a method with "adjust transit" on) read the country's Extra Delivery Days with `db()`: two countries sharing a code (an old clash the edit screen still saves) gave an array, and adding it to the days stopped checkout with a TypeError on PHP 8. It reads the first country with the code (`ORDER BY id LIMIT 1`), as checkout's zone lookup does.
- The site's View Order screen (`get_view_order_screen_content.php`), Order Preview (`get_order_preview.php`) and Shipping Method screen (`get_shipping_method.php`) looked the ship-to and billing country up by code in the countries table: a country deleted after the order printed an empty country line (and a PHP warning on Shipping Method), and a kept one printed the stored English name.
- They now name it through `pg_geo_country_label_site()` from the stored code, as the receipts do: the visitor's language, an edited name kept, a deleted country named from its code.

## What was read clean?
- The country and state forms' checks (`pg_country_form_required_errors()`, `pg_country_form_code_error()`, `pg_state_form_*`): trimmed, 50-character limit, a taken code refused, an old clash kept on edit, delete never held back; CSRF on every post; `validate_ecommerce_access()` on the screens and the same rights on both quick edits.
- `pg_store_country_save()` (one default), `pg_store_country_delete()` (states with their zone places and verified addresses, the country's zone places, `market_countries`): every table that holds a country id is cleared (`states`, `zones_countries_xref`, `tax_zones_countries_xref`, `market_countries`). Orders, ship-tos and address books keep the code.
- The quick edits (`country_list_edit.php`, `state_list_edit.php`): the screen's checks, the same value writes nothing, the old default and relabelled rows redrawn.
- The server-side zip and state required checks on the billing, shipping, address book, affiliate and express order posts.

## What was seen and left?
- With two countries sharing a code, the zip checks (`db("SELECT zip_code_required …")`) require a zip when any of them does, while the form's star follows the last row in name order. Only an old clash reaches it; not changed.
- A changed country code leaves saved address books and open carts on the old code; they then match no zone. Behaviour of the code as the key, not changed.

Related: docs/memory/ui/country-shared-form.md, docs/memory/api/api-store-country-state-writes.md, docs/memory/commerce/country-names-display.md
