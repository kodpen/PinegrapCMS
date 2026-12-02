---
name: picture-tiles-card
description: The Pictures card as picture tiles (PT1, #12924): pg_pb_render_image_picker(), the options sheet and its Compress and scale down switch (PT5), the tile's two twins, the Small mark
---

## Where is the card drawn?
- `pg_pb_render_image_picker($images, $options)` in `product_builder.php`, on Add and Edit Product and Add and Edit Product Group (`includes/forms/product_group_form.php`, whose own "Image Options" card around it went). `$options`: `tags_dialog` (the id of the Template tags dialog, `image_code`) and `user` (the `validate_user()` row).
- The card itself is `#pg_pb_image_drop` (`section.card.pg-pics`): files dropped anywhere on it upload; `.is-over` lights it, `.is-empty` swaps the grid for the dashed empty area with the two buttons.
- The recipe is the backend.src.css block "Look A: picture tiles" and the Design examples pattern "Picture tiles" (`pg_look_examples_picture_tiles_pattern()`).

## What is a tile?
- `.item.pg-pic`: the hidden `selected_images[]`, `img.pg-pic-img` with `data-pg-full` and `data-pg-thumb`, the grip `.pg-pb-move` (arrow keys, read-out place) in `.pg-pic-tools-start`, the menu's dots and Remove in `.pg-pic-tools-end`, `.pg-pic-marks`; the facts as `data-pg-*` (`picture-tiles-menu.md`).
- Two twins draw it: `pg_pb_render_picture_tile()` (stored pictures) and `window.pgPicsTile()` in `backend.src.js` (a pick or an upload, through `software_image_picker()`). A change to one is made in the other.
- The contact photo (`SingleImage`) is one tile of the same recipe, with no grip and no cover (PT7, `ui/contact-shared-form.md`).
- The cover draws the picture itself, the other tiles the 320 px thumb (`pg_image_panel_thumb_url()`, JS twin `window.pgPanelThumbUrl()`); `refreshCoverBadge()` in `product_builder.js` swaps the `src` when the order changes, moves the "Cover" mark, the count and the empty state, and keeps the Add tile last.
- A stock photo kept as its address is drawn as it is, never through the thumb.

## Where is each option?
- The sliders button opens a `.menu` (`.pg-pics-options`, "Upload options"): the switch "Compress and scale down", "Upload to" (`#pg_pb_upload_folder`, still posted with the form), "Image settings" (`pg_settings_link('features', 'pgset-images')`, only when `pg_settings_may_open('features', $user)`), "Template tags" (opens `#image_code`).
- The paragraph of upload rules and the button row are gone.

## How does "Compress and scale down" work? (PT5)
- `pg_pb_render_compress_switch()`: the switch row recipe without its icon tile (`.pg-pics-compress`), `#pg_pb_compress` with no name (posted nowhere), its help naming the shop's product ceiling.
- On whenever the screen opens; saved nowhere. When the shop's `image_product_optimize` is off (`pg_pb_picture_compress_state()`), it is off, disabled and greyed (`.is-locked`) with "Turned off in Image settings".
- Read once per upload (`uploadProfile()`, pure in `pg_pics_menu.js`): off, `image_profile` is left out and `add_file.php` (`pg_upload_image_profile()`) stores the file as sent, the upload cap aside, with no Small check; the line under the tiles says "Stored as sent, without compression."
- Pinned: `tests/picture_compress_switch_test.php`, `tests/add_file_image_profile_test.php`.

## When is a tile marked "Small"?
- Only after an upload on this screen whose answer carries `too_small` (`markSmall()`); a reload or a pick from the library draws no mark. The other marks, Address and File is gone: `picture-tiles-menu.md`.

## Where are the words?
- The menu's file actions landed with PT4 (`picture-tiles-file-actions.md`), the switch with PT5, the variant strip with PT6 (`picture-tiles-variant-strip.md`).
- The words the card's script says come from `pg_pb_picture_upload_labels()`, merged into both label lists (product screen and `pg_pb_render_image_picker_assets()`); the variant strip's too.

Related: docs/memory/ui/picture-tiles-menu.md, docs/memory/ui/picture-tiles-upload-undo.md, docs/memory/plans/product-picture-tiles.md, docs/memory/ui/look-mark-over-picture.md, docs/memory/platform/image-panel-thumbnails.md
