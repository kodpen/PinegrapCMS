---
name: product-attribute-no-thanks
description: The 'No Thanks' option (no_value) on the product page: offered where a product of the group lacks the attribute, classic page and designer catalog detail widget
module: widgets_catalog
---

## When does the product page offer a 'No Thanks' option?
- Only where at least one product of the group (or variant set) has no option of that attribute; that product is the one the 'No Thanks' choice picks. The attribute form's help line says so.
- Classic page: `get_catalog_detail.php` keeps the option when such a product exists.
- Designer catalog detail widget: `_civ_variant_no_value_fill()` (`includes/fn/widgets_catalog.php`) gives each product without the attribute the attribute's first no-value option (by sort order) in its `attrs`, and adds that option to the picker. `pg_civ_variants.js` matches it like any other option.

## What happened before?
- Before the product-attributes-first-use bug hunt, the designer widget offered no 'No Thanks' option and a product lacking an attribute matched no selection: "No products match this selection." and Add to Cart stayed off. Without a no-value option on the attribute this is still so.

Related: docs/memory/commerce/product-attribute-title.md, docs/memory/commerce/products-variant-model.md
