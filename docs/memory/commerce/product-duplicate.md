---
name: product-duplicate
description: What a product copy (duplicate_product() and the bulk duplicate_products.php) keeps: later columns via pg_product_copy_extra_sql(), the gallery, a bundle's contents and refresh
---

## Who calls it?
- `duplicate_product()` in `includes/fn/ecommerce.php`: Edit Product > Duplicate and every product Duplicate Product Group copies.
- The bulk Duplicate Products screen (`duplicate_products.php`, `duplicate_products()`) has its own column list (it rewrites the name, short description and an assortment option) but keeps the same things below with the same helper and lines (after #3705, pinned in `tests/product_duplicate_bulk_test.php`). A change to what a copy keeps goes into both. A bulk copy of a variant set member leaves the set only when its combination clashes (`duplicate-products-hunt.md`).

## What does the copy keep?
- The fixed column list, zones, form fields, submit-form fields, attributes, group links, a price history of its own.
- The fixed prices in other markets (`market_prices`, `pg_market_prices_save()` with `pg_market_prices_for_product()` of the original, product groups bug hunt): before, a copy, and every variant of a Duplicate Product Group copy, sold in a second market at the base price converted.
- The order form's choices and show/hide triggers through `pg_cf_copy_field_choices()` (`includes/fn/custom_form.php`), the same copier a page copy and a variant set's form template use: every option column (administrator address, upload folder, pick list target moved to the copy's field, 0 when not on it) and every `target_options` row with the copy's field and option ids (#13392, `tests/form_choice_copy_test.php`).
- Columns later versions added, each only where the `SELECT *` row has it: `compare_at_price`, `hs_code`/`origin_country` (`pg_product_customs_copy_sql()`), and through `pg_product_copy_extra_sql()` (pure, tested in `tests/product_duplicate_test.php`) `ai_fields` (`pg_ai_fields_copy()`, the texts copied unchanged keep their marks), `vat_exemption_code` (the ERP's zero-rated line code), `bundle`, `bundle_pricing` (anything but `sum` is `fixed`), `bundle_discount_bp` (outside 0–10000 is 0).
- Through the same function `content_amount` with `content_unit` (`product-content-unit-price.md`); a pair the check refuses is copied as none.
- The out-of-stock flag: `out_of_stock` and `out_of_stock_timestamp` (`pg_product_copy_extra_sql()`), by the rule of `pg_pb_apply_stock_flag()` (tracked with nothing left), stamped at the copy's time: unflagged, a sold-out copy was missing from All Out of Stock Products and the dashboard's count (bug hunt product-editing).
- The pictures with their order and alt texts: `pg_product_images_copy()` (`product-pictures-order-alt.md`).
- A bundle: after the INSERT, `pg_bundle_items_save()` with `pg_bundle_items()` of the original, then `pg_bundle_refresh()` derives the copy's stock and price, behind `pg_bundles_ready()`. `$is_bundle` is read before the zone loop reuses `$row`.

## What was wrong before?
- Before #13392 the copy wrote options by six named columns and no `target_options`: every conditional field of the copy showed all the time, and a choice lost its e-mail address, upload folder and pick list target.

## What was wrong before PR #3705?
- The copy showed only the cover picture, lost the AI marks and the VAT exemption code (the ERP default code was used), and a copied bundle became a plain product holding the bundle's cached stock as its own: it sold stock that did not exist and took none from its components.
