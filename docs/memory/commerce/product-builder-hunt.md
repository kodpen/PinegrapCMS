---
name: product-builder-hunt
description: Bug hunt of the Product Builder (Create/Edit Product, product_builder.php) 2026-12-18: the variant JSON reader's PHP 8 TypeError fixed, what read clean, what was left
---

## What was fixed?
- `pg_pb_decode_variants()` handed every row field of the posted `variants_json` to `trim()` or `(string)`: a list or an object in a row (a crafted or broken post) stopped Create and Edit Product with a PHP 8 TypeError or "Array to string conversion" before any check ran.
- A field that is not text now reads as empty (price as `'0'`), a list image is dropped, a row whose SKU is a list is skipped and a list recurring value is left out. A number (a SKU or GTIN of digits) reads as its digits. Test: `tests/product_builder_decode_variants_test.php`.
- `add_product.php` read `$_POST['name']` unguarded: a post without it warned on PHP 8 before "Product ID / SKU is required".

## What read clean?
- Prices: `pg_pb_price_to_cents()` rounds, `pg_pb_price_above_column_top()` guards the unit price and the extra shipping cost, the compare-at price by length; group mode's row prices are bounded by `pg_catalog_variant_set_check()`; a single-combination matrix posts the main `#price`, so it goes through the same check.
- CSRF (`validate_token_field()` on both screens), the list-field refusal, the contributor's contact group check, the binned product refusal, the bundle component refusal on delete.
- Escaping of the screen's values, the submit-form rows (`encode_json` escapes `/`), `escape_javascript()` (`</` and `<!`), the label JSON; every `label()` key product_builder.js uses is sent translated from PHP.
- The edit save: the guarded stock write over the opened count, the group link difference, the attribute rewrite, the address kept unless changed, the price history and marketplace queue.
- A refused Create Product save (Min. Quantity above Max. Quantity) comes back on "Go back" with the SKU, name, price and title as typed (sandbox, 2026-12-18).
- The screen at 1440, 834 and 390 px, light and dark, on the sandbox's recurring donation and on the empty Create screen: no overflow, no PHP notice in the page.

## What was left?
- The per-variant recurring boxes (Number of Payments, Start) are not checked by `pg_pb_number_fields_problem()`; the browser's `type="number" min="0"` keeps out what the main boxes refuse, so only a crafted post reaches the columns, where the non-strict session stores 0.
- `pg_pb_load_product()` reads `products_images_xref` with no `ORDER BY`; the rows come back in insert order on InnoDB.

Related: commerce/product-variants-hunt.md, commerce/products-quick-edit-hunt.md, ui/product-ease-round.md
