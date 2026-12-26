---
name: product-attribute-several-on-product
description: A product's several options of a marked attribute: the tick lists on Create and Edit Product, the save's merge under the lock, copies, the line on the product page, the filter
module: product_several_options
---

## Where does a person give a product several options?
- Create and Edit Product, card "Product Attributes" (on Create "Variants"), under the plain attributes: a list of ticks for each marked attribute that has options (`includes/forms/product_several_form.php`, `assets/js/product_several.js`). Over 12 options: a search, All / Chosen, the chosen as tags, the look of "Products to Include" ([[product-group-ease-round]]).
- A quality of one option on Create: `edit-product-attribute-kinds.md`.
- They are plain posted check boxes, `several_options[]`, and never reach `variants_json`: on Create Product they make no combination, and every variant of the new set gets the same ticks. `several_shown` names the attributes drawn as ticks, `several_were` the options the product had when the screen opened.
- A list field must be named in `pg_pb_list_fields()`, or every save is refused.

## What does a save write?
- `pg_product_options_screen_write()` (`includes/fn/product_several_options.php`) takes `pg_product_attribute_several_lock()`, reads the marks and the product's rows again and writes what `pg_product_options_after()` answers, plain attributes first; nothing when the product has it already.
- A marked attribute: only what was ticked or unticked on this screen changes. An option another person added meanwhile stays, also when the attribute got its mark after the screen was opened.
- The mark taken off meanwhile: one tick is kept (the option the product had, else the first), and the notice names the attribute.
- A plain attribute keeps its one option as before. A save puts several plain attributes in the cards' order (by name), as before.

## What do the copies do?
- Duplicate, and Duplicate Product Group with "Also duplicate Products", copy every row (`duplicate_product()`).
- The bulk copy (`duplicate_products.php`) copies every row; an option chosen in its "Product Attribute" field replaces all the product's options of that attribute and is written once. Before, it was written once for each option replaced.
- Product import and supplier feeds write options only when they make a product; a later run touches none.

## What does a visitor see?
- One line, "Fits: A, B, C", after the plain attributes, in the attribute's own option order, a "No Thanks" option left out. The comma follows the page's language (`pg_product_several_join()`), and title and options are translated one by one before they are joined: `pg_tr_joined_text()` stops at 30 parts.
- Designer: the list `product.attributes` gives one row for a marked attribute (`pg_product_several_fold_rows()`), on the product page, on cards and for a picked variant.
- Classic page: `pg_product_several_page_html()`. Of a set, what all variants share is always shown; the rest when its variant is chosen (`data-pg-quality-of`, `frontend.src.js` and its twin `frontend.min.js`), or after the product's name where one list picks the product.
- A custom layout prints it with `<?=$qualities ?>`; the default template and the sample site's layouts have it. A layout saved before does not, until the line is added; converted to a widget, the line is reported as left out where the shop has a marked attribute.
- The barcode label leaves marked attributes out, on Edit Product and on the products list (`docs/memory/commerce/barcode-label-data.md`).

## How does the filter work with it?
- The catalogue listing asks EXISTS for each chosen option and groups by product: a product with three options is found by each, listed once and counted once, paging included. The options carry no counts.

## Test?
- `tests/product_several_options_test.php`.

Related: docs/memory/commerce/product-attribute-several.md, docs/memory/commerce/product-attribute-several-goes-out.md, docs/memory/commerce/product-screen-save-checks.md, docs/memory/designer/widget-lists-product.md
