---
name: edit-product-attribute-kinds
description: Edit Product and an attribute's kind and use: an option's dot, the number box, a view's slots bound to the product's own pictures, who keeps the binding, a quality on Create Product, the API's image
module: product_view_pictures
---

## What does the attribute card show? (PR #21297)
- `pg_pb_render_option_chip($option, $checked, $setting)`: a color or swatch before the label (`pg_product_attribute_dot()`, hidden from a screen reader, as the label follows), a number with its unit. `pg_pb_attributes_drawn()` is `pg_pb_attributes()` with deleted swatches blanked once; a save uses the plain one.
- A `number` attribute has a box in place of "+" (`pg_pb_render_number_box()`). `product_attribute_action.php` answers `found` with the option of that label or amount (`pg_product_attribute_number_option()`, under the lock), else adds it. A number typed and not used stops the save.
- An option added with "+" takes the place of the ticked one. Before, both stayed ticked and the save kept the old one.

## Where is a view's picture chosen?
- In a slot an option under the cards (`includes/forms/product_view_form.php`, `assets/js/product_view_pictures.js`), the "Value rows" of Design examples. The choice is `pgPicsMenu.sheet()` with `one: true`: the Pictures card's tiles of that moment, those not saved yet too.
- A tile taken off empties its slot, Undo fills it, "Replace…" moves it to the new picture. The tile's badge `.pg-pic-mark-view` is drawn by the script alone.
- Create Product has no slots: each variant has pictures of its own.

## What does a save write?
- `view_pictures[option]` and `view_were[option]`: only a slot that differs from how the screen opened is written (`pg_product_view_rows_after()`), so a form without slots, or another person's change, loses nothing. A picture that is not the product's own is refused in silence.
- A row whose picture left the product goes, on every save of the screen.

## Who else keeps the binding true?
- `pg_product_view_pictures_keep($id, $images, $moved, $exec)`, called by `pg_product_images_write()` (API, Workspace, fetched pictures) and by the product import. A new writer of a product's pictures calls it. `$moved` is old name => new name: an address that became a file keeps its option.
- An Undo of a Workspace change of `images` brings the pictures back, not the binding.
- All copies carry it: Duplicate, a group's copy, the bulk copy (sandbox, 2026-12-26). The bulk copy's "Product Attribute" offers no view: one option would replace all its pictures.

## What must a reader of the shop know?
- A view's row may have no picture (the API can write one): skip it. The name may be a deleted file: blank with `pg_product_rows_pictures_shown()`. Order by the option's `sort_order`, not the row's.

## Where does a quality of one option stand?
- Edit Product: its card. Create Product: radio buttons beside the ticks of marked qualities (`pg_product_several_fields_html(…, true)`), as the cards there make variants; every variant gets it. The Preview draws no selector for it.

## What do the API and the Workspace give?
- `attributes[].image` of a product: the address as `images` has it, else null. `read_record` of a product: `image`, a file name (`ws_pr_options_read()`). Read only: `__options` stays ids alone, or every change would compare as changed.

## What does it cost?
- Edit Product: 121 queries with 6 attributes and with 16, 58 options and 30 pictures; 122 before this. The API: 10 for 1 product and for 51 (sandbox, 2026-12-26).

## Test?
- `tests/edit_product_attribute_kinds_test.php`.

Related: docs/memory/commerce/product-attribute-kinds-model.md, docs/memory/commerce/product-attribute-kinds-screens-panel.md, docs/memory/commerce/product-attribute-several-on-product.md, docs/memory/ui/picture-tiles-card.md
