---
name: product-screen-long-labels
description: Create and Edit Product with a long option label (up to 255 characters) or a stored name holding markup: which parts wrap, where each rule is, how names are escaped
---

## What happens with a long option label?
- It wraps inside its part at every width; before, the chip was as wide as its text and the screen scrolled sideways (768 px too wide at 1440, 1,520 px on a 390 px phone, #17952).
- The option chip: `.pg-pb-option + .btn` in `backend.src.css`, radius `1rem`. The label carries no `rounded-pill`: that utility beats the rule and draws a wrapped chip as an oval. Short chips look the same.
- The rest is in `pg_pb_render_styles()` (`product_builder.php`): the Combinations badges (`#pg_pb_combo_preview .badge`), the Price Rules label (below 576 px it stands above its value box when it has no room beside it), the first column of "Variants to Create" (`text-break`, at least 8rem from 1024 px), the template tokens (`.pg-pb-token`).

## How are stored names escaped here?
- `lang()` does not escape its values: a stored name goes in as `h($name)`, or the whole sentence is wrapped in `h()`. The membership contact group's name was printed as markup (#17976).
- The barcode card's inline script (`window._pgBarcodeOpts`) uses `json_encode(…, JSON_HEX_TAG)`: a Product Name holding `<!--<script>` kept the browser from seeing the script's end, and the barcode card got no data.

## What read clean?
- Names with markup in contact groups, folders, pages, product groups, options, attributes, zones and shipping methods on both screens; long labels on Edit Product Group, Edit Product Attribute and the attributes, product group and Variant Sets lists, 1440 and 390 px.

Tests: `tests/product_builder_stored_names_test.php`. Related: docs/memory/ui/long-names-hunt.md, docs/memory/commerce/product-screen-save-checks.md
