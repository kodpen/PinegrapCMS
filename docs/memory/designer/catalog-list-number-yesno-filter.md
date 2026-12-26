---
name: catalog-list-number-yesno-filter
description: The designed Catalog List filters by a number attribute's range (two boxes and a slider, with the unit) and by one tick for a yes or no attribute; the address, the unit's one writer, the import
module: catalog_list_range
---

## How does a Catalog List filter by a number or by yes or no?
- A `number` attribute is a range between the smallest and the largest amount among the products the list shows this visitor: two boxes, the unit, "Apply" and a slider of two native range inputs. No range when all have one amount and none is chosen.
- A `yesno` attribute is one tick with the attribute's name: ticked shows the products that have it, not ticked shows all.
- "Attribute filter style" does not change either. A "No Thanks" option (`no_value`) counts in neither.
- The range reads `product_attribute_options.amount`, never the label: 9 < 10 < 100, 2.5, -4. An amount of 0 counts only when the label holds a 0, as an option whose label is no number ("Custom", kept by an import) has 0 there.

## What does the address hold?
- `pg_attr_<id>=9..45`, `9..`, `..45` with a decimal point in every language; a tick is `pg_attr_<id>=1`. The boxes post `pg_attr_<id>[min]` and `[max]` as the visitor types; `pg_catalog_range_filters()` reads them by the site's rule at once.
- An old link with an option's id of a `number` attribute means that option's amount. From above to is turned round. Text, "..", an amount that is too big: that end is ignored, never an error. A range nothing meets says "No products found." with its chip.
- The canonical address carries no filter, as with the price range.

## Whose options does the filter name?
- Only those of products the list shows this visitor. An option or attribute named by the address alone is read through `pg_catalog_open_holders_sql()` (`catalog_reach.php`): products in no closed group.

## Who writes "12 cm"?
- `pg_product_attribute_value_text($attribute, $label)` in `product_attribute_kinds.php`, alone: product pages (designed and classic), chips, the product label of carts and orders, Create Product, Edit Several Products, Duplicate Products. The unit is a site text (`translation_uses` owner `attribute`, field `unit`). Feeds and product data keep their own rules.

## Where is the code?
- `includes/fn/catalog_list_range.php`, required by the listing, never by `functions.php`. The price range and this one share `pg_catalog_range_form_html()` (`widgets_catalog.php`).
- `assets/js/pg_catalog_range.js` (not bundled; raise its `?v=`): the slider writes the boxes and the boxes move the slider. Arrow keys work on each thumb.
- Without script the slider is not drawn and the "Filters" panel, which only a script opens, stands open in the page.
- Canvas twins in `style_designer.src.js`: `_sdCatalogRangeFormHtml()`, `_sdCatalogRangeFilterHtml()`, byte for byte.

## How does an import write these kinds?
- `pg_import_product_option()`: a number finds the option of the same amount ("10" and "10.0" are one); "yes" takes the attribute's one option; "no" takes or makes a `no_value` option.

## What does it cost?
- A shop without these kinds: the same HTML and the same queries. With them: one query more a page.
- 3,000 products, two number attributes of 200 values and a yes or no: 24 cards 115 ms and 48 cards 124 ms, as before; 13 ms for the range's count, 38 ms for the smallest and largest (MariaDB; confirmed 1, 2026-12-26).

Tests: `tests/catalog_list_range_test.php`.

Related: [[catalog-list-choice-by-kind]], [[catalog-filter-group-cards]], [[catalog-filter-into-groups]]
