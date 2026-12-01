---
name: product-picture-tiles
description: Plan (owner 2026-12-01): the Pictures card of the product and product group screens and the variant strip on one part, picture tiles, with a picture's menu and upload options; steps PT1-PT7
priority: 6
---

## What is asked?
- Owner (2026-12-01, agent channel message 280, with a picture of the card): modernise the parts that choose and order pictures, the order and remove buttons too; the architect draws them with the way they are used; options for a product's picture, the image optimisation ones among them; the way without a schema change.

## Where is it drawn and described?
- The drawing: `ui/picture-tiles-drawing/tiles.html` with its dark and light pictures, eight boards. In words: `product-picture-tiles-screens.md`. Where the two differ the drawing wins; what neither says the worker asks of the architect (`workflow/architect-draws-new-part.md`).

## Which rules hold?
- No schema change and no new setting: the first of the hidden `selected_images[]` stays the cover (`products.image_name`), the rest `products_images_xref` in order; a picture's facts are its `files` row's.
- A picture chosen from the library is still never changed by itself (`platform/image-settings-and-product-upload.md`). Only a menu action a person chose changes a file, and it is the File Manager's own action with its rights.
- Marks and tools over a picture take the media mark tokens, one value in both themes; a second mark makes them a recipe (`ui/look-mark-over-picture.md`).
- Look A parts only (`pg-button`, `pg-icon-button`, the menu and sheet recipes); the part joins the Design examples screen with PT1.
- The keyboard path stays: the grip, the arrow keys, the place read out.

## Which steps?
- PT1 (M) The part and the card: tiles, cover, tools, add tile, empty and drop states, the options sheet.
- PT2 (M) Uploads as tiles and the line under the tiles; Remove with Undo.
- PT3 (M) A picture's menu: facts, Make cover, View, Replace, Show in File Manager; the Address and File is gone marks; the phone sheet.
- PT4 (M) The menu's file actions: Optimize, Scale down, Rotate, Edit picture.
- PT5 (S) "Compress and scale down" in the options sheet.
- PT6 (M) The variant strip: small tiles, order, the plus's sheet of the product's pictures.
- PT7 (S) The contact photo on the tile and its menu.

## Which order?
- One after the other: every step works in `product_builder.php`, `assets/js/product_builder.js` and the picker part of `backend.src.js`. PT7 (`includes/forms/contact_form.php`) may run beside PT6.
- Each step opens the product screen on a sandbox, wide and phone, dark and light, and fills the PR's "Screen check".
- Details: `product-picture-tiles-steps.md`.

## What waits for the owner?
- Nothing. He asked to see the drawing: it is posted under his message, and his word on it corrects the drawing and these files.

## What is not built?
- Alt text or a caption per picture, a crop kept per product, a cover of another shape: each needs a column.
- Choosing several tiles at once; a percentage before Optimize runs (it costs a full recompress, `platform/image-settings-and-product-upload.md`).

## Close-out
- The architect deletes the three plan files once the steps have landed and writes `ui/picture-tiles.md` from the PRs; the drawing stays.
