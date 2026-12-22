---
name: picker-long-selects
description: Selects of every product or account that became picker fields (Short Link, Campaign Profile, Cheques and Notes), pg_picker_product_field(), the required mark, and the screens left
module: picker
---

## Which screens stopped writing every record into the page?
- Create and Edit Short Link ("Product") and Create and Edit Campaign Profile ("Product" of the action Product Ordered), through `pg_picker_product_field()`; Cheques and Notes ("Account"), through `pg_picker_erp_account_field()`.
- The reason (#17941): with 5,000 products or accounts the page was 400 to 570 KB with about 5,000 options; it is now under 200 KB and the browser asks `picker.php` for what is typed.

## Which screens are left?
- Create and Edit Product (`select_product()` for the required product in `product_builder.php`), the calendar event form (Reservation Product in `includes/forms/calendar_event_form.php`), Create Calendar Event and Edit Page.

## What does pg_picker_product_field() keep of the select?
- It offers every product outside the Recycle Bin, disabled ones marked, and shows a binned one only when the record already has it (`$keep_id`).
- A deleted product leaves the field empty and posts nothing (`pg_picker_product_field_value()`). `pg_picker_field('product', …)` alone would post the gone id: the campaign profile's save only checks that a product is given, so it would keep a profile that never sends.
- The price, which the select's options carried, is not shown: the line under the SKU is the short description and "Disabled".

## How is a picker field required?
- `'required' => true` puts the mark on the text box, never on the hidden input, which a browser does not check. The box takes the field's id, so a script that sets `required` by id (`change_email_campaign_profile_action()`) keeps working.
- On a phone the box is read-only while its sheet is used, and a browser does not check a read-only box: the server's check is the one that counts.

Tests: `tests/picker_long_selects_test.php`, `tests/catalog_bin_test.php`, `tests/main_informations_cards_test.php` (the posted names).

Related: docs/memory/ui/picker-registry.md, docs/memory/ui/picker-product-kind.md, docs/memory/ui/picker-erp-account-kind.md
