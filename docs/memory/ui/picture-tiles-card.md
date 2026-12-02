---
name: picture-tiles-card
description: The Pictures card as picture tiles (PT1, #12924): pg_pb_render_image_picker() and its options, the tile markup's two twins, the cover's full picture, the Small mark, what the next step changes
---

## Where is the card drawn?
- `pg_pb_render_image_picker($images, $options)` in `product_builder.php`, on Add and Edit Product and Add and Edit Product Group (`includes/forms/product_group_form.php`, whose own "Image Options" card around it went). `$options`: `tags_dialog` (the id of the Template tags dialog, `image_code`) and `user` (the `validate_user()` row).
- The card itself is `#pg_pb_image_drop` (`section.card.pg-pics`): files dropped anywhere on it upload; `.is-over` lights it, `.is-empty` swaps the grid for the dashed empty area with the two buttons.
- The recipe is the backend.src.css block "Look A: picture tiles" and the Design examples pattern "Picture tiles" (`pg_look_examples_picture_tiles_pattern()`).

## What is a tile?
- `.item.pg-pic`: the hidden `selected_images[]`, `img.pg-pic-img` with `data-pg-full` and `data-pg-thumb`, the grip `.pg-pb-move` (arrow keys, read-out place) in `.pg-pic-tools-start`, the menu's dots and Remove in `.pg-pic-tools-end`, `.pg-pic-marks`; the facts as `data-pg-*` (`picture-tiles-menu.md`).
- Two twins draw it: `pg_pb_render_picture_tile()` (stored pictures) and `window.pgPicsTile()` in `backend.src.js` (a pick or an upload, through `software_image_picker()`). A change to one is made in the other.
- The contact photo (`SingleImage`) keeps the old markup until PT7.
- The cover draws the picture itself, the other tiles the 320 px thumb (`pg_image_panel_thumb_url()`, JS twin `window.pgPanelThumbUrl()`); `refreshCoverBadge()` in `product_builder.js` swaps the `src` when the order changes, moves the "Cover" mark, the count and the empty state, and keeps the Add tile last.
- A stock photo kept as its address is drawn as it is, never through the thumb.

## Where is each option?
- The sliders button opens a `.menu` (`.pg-pics-options`): "Upload to" (`#pg_pb_upload_folder`, still posted with the form), "Image settings" (`pg_settings_link('features', 'pgset-images')`, only when `pg_settings_may_open('features', $user)`), "Template tags" (opens `#image_code`).
- The paragraph of upload rules and the button row are gone.

## When is a tile marked "Small"?
- Only after an upload on this screen whose answer carries `too_small` (`markSmall()`); a reload or a pick from the library draws no mark. The other marks, Address and File is gone: `picture-tiles-menu.md`.

## What is left for the next steps?
- The menu's file actions landed with PT4 (`picture-tiles-file-actions.md`); PT5 adds the switch to the options sheet.
- The words the card's script says come from `pg_pb_picture_upload_labels()`, merged into both label lists (product screen and `pg_pb_render_image_picker_assets()`).

Related: docs/memory/ui/picture-tiles-menu.md, docs/memory/ui/picture-tiles-upload-undo.md, docs/memory/plans/product-picture-tiles.md, docs/memory/ui/look-mark-over-picture.md, docs/memory/platform/image-panel-thumbnails.md
