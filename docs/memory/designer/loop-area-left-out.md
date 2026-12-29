---
name: loop-area-left-out
description: A widget's loop area the site leaves out (Cart Link, sign-in region, error page, one-screen kinds): nothing new lands in it, what stands there is hidden and may be moved out (#23069)
---

## Which widgets leave their loop area out?
- The ones whose renderer replaces `<!--pg-loop-slot-->` with nothing: `_SW_ONE_SCREEN` (`error_page`, `login_region`, `cart_link`, `account_email`, `menu_sequence_region`, `billing_information`, `order_preview`, `affiliate_sign_up_form`), `_SW_ACCOUNT_SINGLE`, and `my_account` without its list of submissions. `_sdLoopLeftOut(cfg)` in `style_designer.src.js` answers it.
- Not the same as `_sdLoopIsSingle()`: sign in, forgot password, sign-up, membership, custom form and the form, catalog and calendar item views print a filled loop once. An element put there is on the site.
- A list inside the widget (`loop_area` with `props.source`, as "Products in the cart") is no such area; it prints wherever it stands outside the main loop area.
- A new kind that drops the slot goes into the list. `tests/designer_loop_left_out_test.php` reads each named kind's renderer for the replacement.

## Where does something new land when that area is aimed at?
- Right after the area, in the widget: `_sdBesideLeftOut(list, target)` returns `{ parent, sib, ok }`. One level further out while the parent does not take it (a row and a paragraph), never out of the widget.
- Paste, Duplicate (one or several), the Overview drop, the "Move…" window and the move keys ask it. `canDrop()` refuses the area itself (`_sdLeftOutBlocks()`), so the palette's double-click finds the same place by its own walk (`_sdInsertSpot()`), and the canvas takes no drop there.
- An element that already stands right after the area stays: "already here".

## What of a design that already holds a part there?
- It is kept, saved and never printed by itself: published pages would change.
- The canvas does not draw the area. Its Overview row carries the crossed eye (`.sd-tree-off-badge`, "Hidden on the canvas"), and the Options of an element in it say that it is not on the site (`_sdLeftOutHint()`).
- It may be reordered in the area and moved out of it by drag, keys or the window. A copy of it lands beside the area.

## Why? (issue #23069)
- A mini cart put into the Cart Link's Loop Area stood on the canvas and was missing on the site: a single kind hid only an empty area, so a filled one was drawn as if printed, while `_render_system_widget_cart_link()` cut the slot out.

## Which roads have no such rule?
- The assistant and the API write page trees and plain shared components only, never a system widget's tree, so neither can put a part there.
- "Add item" of a composite block and wrapping only extend what already stands in the area.

Related: docs/memory/designer/account-widget-forms.md, docs/memory/designer/palette-insert-at-selection.md, docs/memory/designer/designer-paste-clipboard.md, docs/memory/designer/widget-lists-cart.md
