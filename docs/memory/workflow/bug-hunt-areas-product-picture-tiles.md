---
name: bug-hunt-areas-product-picture-tiles
description: Bug hunt of the product picture tiles PT3 to PT7 (2026-12-03): picture menu, file actions, compress switch, variant strip, contact photo; fixed, clean, left
---

## Which area and files?
- The steps of `[plan:product-picture-tiles]` PT3 to PT7 (#12996, #13005, #13015, #13027, #13028): `assets/js/pg_pics_menu.js`, the picture parts of `assets/js/product_builder.js` and `product_builder.php`, `includes/fn/picture_file_actions.php`, `pg_panel_picture_file()` in `includes/panel/explorer.php`, `optimize_image.php`'s limits, `pg_upload_image_profile()`, `assets/js/pg_contact_photo.js`, the photo part of `includes/forms/contact_form.php`, `pgPicsTile()` in `backend.src.js`.
- Hunted in PR #13089 `[iş] Bug hunt — product-picture-tiles`.

## What was fixed?
- Replace… on a card tile after a variant strip's Choose from Files put the new picture into that strip and left the card's tile as it was, saying nothing: the patched `software_image_picker()` still pointed at the strip (`pickerTarget`). Replace clears it first (`picture-tiles-menu.md`).
- An SVG (or another kind the image engine cannot take) on the card was offered Optimize, Scale down and the turns, each refused by the server. They are greyed now, Scale down left out (`picture-tiles-file-actions.md`).

## What read clean?
- The endpoint's gate (token, address, deleted file, ERP document, Recycle Bin, folder right, design file below Designer) and its answer; the shared quarter turn and Edit File's use of it; `optimize_image()`'s limits.
- The tile's facts (server, pick, upload), the menu's keys and phone sheet, View, Show in File Manager, the Artifact Canvas return, the cache-busting `v=`.
- The compress switch and `pg_upload_image_profile()`; the variant strip's drag, keys, cross, sheet and upload; the contact photo's tile, Remove and Undo, gone file and address states, and what the save reads.

## What was left?
- With the switch off, a photo over the server's upload cap is still scaled down in the browser to fit, and the line says "Stored as sent"; needed for the upload to go through, so left as is.
