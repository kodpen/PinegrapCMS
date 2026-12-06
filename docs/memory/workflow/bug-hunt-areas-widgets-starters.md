---
name: bug-hunt-areas-widgets-starters
description: Bug hunt of the designer widget starters (#13815): the layout gallery's Starters of seven widget kinds, four faults fixed, one bug issue, what read clean
module: widgets_starters
---

## What did the hunt read?
- `includes/fn/widgets_starters.php`, `pg_sw_starter_layouts()` in `widgets_gallery.php`, `tests/widget_starters_test.php`, and against them the editor's Default trees (`_buildStarterTree()`), Try (`_sdLgStarterTree()`, `_sdLgStarterBody()`) and the renderers of each kind.

## What did it fix? (#13815)
- Form detail (`form_item_view`) starters: with no record the renderer keeps the layout around the record as designed (`pg_sw_prune_record_layout()`), so "A card with a heading band" drew an empty card headed "Record details" and the plain one a bare line under "There is no record to show.". The frame now carries `eo_visible_if: record_found`.
- Recent comments (`comments_recent`) starters dropped the status line: with Show set to the visitor's own or to those awaiting approval, an unpublished comment read as published. Both now carry `__comment_status` on `comment_is_pending`, as the Default does.
- Cart starters put Proceed to Checkout before Update; both submit the cart form, so Enter in a quantity box left for the checkout. Update now comes first, as in the Default.
- Product detail starters cut the brand, the out-of-stock note and the pre-order note on the server (`show_if` not empty); on a select group's page the variant script then had no element to write the picked variant's value into. They now carry no condition and hide while empty (`[data-pg-bind]:empty`).

## What became an issue?
- #13819: the catalog "Picture tiles with a label" starter's stretched link sits inside the absolutely placed label, so only the label opens the product, not the picture.

## What read clean?
- The Reviews heading of the product starters (the renderer drops the section with an empty comments block), the cart's empty state (a tree without `has_items` draws the message alone), nested forms (cart controls use `form=`), `props: []` from PHP (`_sdTreeObjects()`), loop holders and `wrap`, the order preview's kept parts and flags.
- Left: the product starters' Description and Details sections keep `show_if` on the section; a group whose first variant has no text loses another variant's.
