---
name: catalog-select-group-settings
description: The Catalog widget's "Select-Type Group Settings": how the three are saved, that no page output reads them, the test that finds a panel control nobody listens to
module: widgets_catalog
---

## What do the three settings do on the site?
- Nothing. `_render_system_widget_catalog_listing()` reads `attribute_display`, `show_add_to_cart` and `out_of_stock_behavior` into variables that no later line uses. Tried on a sandbox with a `select` group whose one variant is sold out: the page is the same for all 12 combinations (confirmed 1, 2026-12-26).
- The text under "Add to cart button" names a `data-pg-show-cart="1"` attribute; no page carries it and no script reads it.
- A `select` group's card leads to the product page, where the variant is chosen ([[catalog-listing-system-widget]]). There "Variant style" of the Catalog Detail widget sets the look, and a sold-out variant dims Add to Cart (`commerce/sold-out-product-page.md`).

## Can a sold-out variant reach the cart?
- `catalog_detail.php` refuses the post of a variant that is tracked, has none left and takes no back order, whatever a widget's setting says (confirmed 1, 2026-12-26).

## How are they saved?
- Each through `_patchSysCfg()`, its own key alone ([[widget-settings-two-windows]]). Before, no handler listened and a choice was gone at the next draw.
- The assistants and the API set no setting of a system widget: `set_props` refuses one (`pg_design_ai_island_props()`).

## How is a control without a handler found?
- `tests/widget_panel_controls_test.php` reads the source: every input, select and textarea of a widget panel needs a reader of its id, of a class of its own or of a data attribute. These three were the only ones without.
