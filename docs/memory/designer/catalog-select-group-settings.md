---
name: catalog-select-group-settings
description: Why the Catalog widget has no settings of its own for select-type groups (variant look, Add to Cart, sold-out variants), and the test that finds a widget panel control nobody listens to
module: widgets_catalog
---

## Where is a variant's look, cart button and sold-out state set?
- Not on the Catalog widget: a `select` group's card leads to the product page, where the variant is chosen ([[catalog-listing-system-widget]]). There "Variant style" of the Catalog Detail widget sets the look, and a sold-out variant dims Add to Cart (`commerce/sold-out-product-page.md`). The card's dots follow the attribute's kind ([[catalog-list-choice-by-kind]]).
- The panel had a section "Select-Type Group Settings" with "Attribute display", "Add to cart button" and "Out of stock behaviour". They saved nothing and no page output used them: the same page for all 12 combinations. Removed in #21681 with their unused reads.
- `attribute_display`, `show_add_to_cart` and `out_of_stock_behavior` left in a stored configuration are ignored and stay there.
- Choosing a variant and Add to Cart on the group's card is not built.

## Can a sold-out variant reach the cart?
- `catalog_detail.php` refuses the post of a variant that is tracked, has none left and takes no back order (confirmed 1, 2026-12-26).

## How is a control without a handler found?
- `tests/widget_panel_controls_test.php` reads `style_designer.src.js`: every input, select and textarea of a widget panel needs a reader of its id, of a class of its own or of a data attribute. A new control comes with its handler, which writes through `_patchSysCfg()` ([[widget-settings-two-windows]]).

## Do the assistants set a system widget's settings?
- No: `set_props` refuses a system widget (`pg_design_ai_island_props()`), and the external API has no field for them.
