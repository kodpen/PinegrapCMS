---
name: picker-long-selects
description: Selects of every product, account or form that became picker fields (short link, campaign, calendar event, page form, product, cheques), pg_picker_product_field(), who still gets a select
module: picker
---

## Which screens stopped writing every record into the page?
- Create and Edit Short Link ("Product") and Create and Edit Campaign Profile ("Product" of the action Product Ordered), through `pg_picker_product_field()`; Cheques and Notes ("Account"), through `pg_picker_erp_account_field()`.
- Create and Edit Calendar Event ("Reservation Product", `pg_calendar_event_form_product_field()`) and the two "Custom Form" settings of Create and Edit Page (`pg_page_form_custom_form_field()`, kind `page_form`).
- Create and Edit Product ("Requires Product"), `pg_picker_field('product', …)` in `product_builder.php`. `select_product()` has no caller left in the code.
- The reason (#17941): with 5,000 products or accounts the page was 400 to 570 KB with about 5,000 options; it is now about 200 KB (the product editor 700 to 350 KB) and the browser asks `picker.php` for what is typed.

## Who still gets the select?
- Calendar event: a User without the commerce right (`picker.php` answers them 403) and everyone while the shop is off, when only the event's own product is offered (`pg_calendar_event_form_product_searched()`).
- Page form: a User whose stored form is in a folder they may not edit; the select names it, the picker field would show a lock.
- The page form's picker field shows and searches the page name; the select showed the form name.

## What do an event and a product do with a deleted product?
- The field shows it as not found and posts it unchanged. The event can be saved, visitors get no reserve button. A product that requires a deleted one cannot be ordered (`commerce/cart-product-changes-hunt.md`): the note on the field says why, clearing it helps. Unlike the short link and the campaign profile below. The select (see above) still drops it.

## What does pg_picker_product_field() keep of the select?
- It offers every product outside the Recycle Bin, disabled ones marked, and shows a binned one only when the record already has it (`$keep_id`).
- A deleted product leaves the field empty and posts nothing (`pg_picker_product_field_value()`). `pg_picker_field('product', …)` alone would post the gone id: the campaign profile's save only checks that a product is given, so it would keep a profile that never sends.
- The price, which the select's options carried, is not shown: the line under the SKU is the short description and "Disabled".

## How is a picker field required?
- `'required' => true` puts the mark on the text box, never on the hidden input, which a browser does not check. The box takes the field's id, so a script that sets `required` by id (`change_email_campaign_profile_action()`) keeps working.
- On a phone the box is read-only while its sheet is used, and a browser does not check a read-only box: the server's check is the one that counts.

Tests: `tests/picker_long_selects_test.php`, `tests/catalog_bin_test.php`, `tests/shop_off_event_short_link_test.php`, `tests/main_informations_cards_test.php` (the posted names).

Related: docs/memory/ui/picker-registry.md, docs/memory/ui/picker-product-kind.md, docs/memory/ui/picker-erp-account-kind.md
