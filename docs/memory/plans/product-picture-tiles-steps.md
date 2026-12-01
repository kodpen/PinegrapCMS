---
name: product-picture-tiles-steps
description: Plan product-picture-tiles: what each step PT1-PT7 changes, where, and what it leaves to the next
---

## What does PT1 change (the part and the card)?
- Recipe classes in `backend.src.css` for the grid, the tile, its tools bar and its marks, on the media mark tokens; a "Picture tiles" pattern on the Design examples screen.
- `pg_pb_render_image_picker()` draws the card of board 2; the tile markup that `software_image_picker()` appends (`backend.src.js`) and `refreshCoverBadge()` follow it. SortableJS and the grip's keys stay; the cover's size comes from the first place, by CSS.
- Tools: the grip and Remove (the menu button comes with PT3). The options sheet holds "Upload to", "Image settings" and "Template tags"; the paragraph of rules and the button row go. The "Small" mark is set from the upload's `too_small` answer.
- Tiles draw the 320 px panel thumb (`pg_image_panel_thumb_url()`), the cover the picture itself.
- Add and Edit Product Group draw the same function: both are opened.

## What does PT2 change (uploads as tiles, the line, Undo)?
- Each file sent is a tile with its own bar; `#pg_pb_image_progress` and `#pg_pb_image_notice` go, their messages become the line's sentences or a refused tile.
- Remove and the Delete key take the tile out and keep it for Undo until the next action; Home on the grip.

## What does PT3 change (the menu)?
- The facts (width, height, weight, kind, optimised, missing) are printed with the tiles and come with a pick's or an upload's answer: no request per tile.
- Make cover, View (`pg_lightbox.js`), Replace, Show in File Manager, Remove; the marks "Address" and "File is gone" (`ui/deleted-picture-fallback.md`); the phone sheet with the two move rows.

## What does PT4 change (file actions)?
- One JSON endpoint behind the gate of the File Manager's own actions: the right to edit that file and the CSRF token; `optimize_image()` in its two modes and the engine's rotate, the branch of `edit_file.php` made a shared function. It answers the file's new facts; the tile asks for its picture again past the cache.
- Scale down sits behind the confirm with its effects.
- Edit picture opens the Artifact Canvas on the file in a new tab, so nothing typed on the product is lost; when the screen has the focus again the tile asks for its picture and facts anew.

## What does PT5 change (the switch)?
- Off: the upload goes without `image_profile=product`, so `add_file.php` stores it as sent. Nothing is saved; the shop's `image_product_optimize` off greys the switch.

## What does PT6 change (the variant strip)?
- `imageChip()` and `imageAddChip()` on the small tile; Sortable on each strip; the plus's sheet lists the card's pictures of that moment and ticks the row's; the picker and the upload stay the way to bring another.

## What does PT7 change (the contact photo)?
- `pg_contact_form_picture_card()`: the one tile with its menu (View, Replace, Remove, the file actions); no grid and no cover.

## Which keys does the card have? (board 8)
- Tab: grip, menu, Remove. On the grip the arrow keys move the tile (today's) and Home makes it the cover (PT2); Delete removes with Undo (PT2); Escape closes a menu or sheet and puts a carried tile back.

## What does every step's PR say?
- The board it followed and where it left it; how many old `btn btn-` lines it took out; what it could not open on the sandbox.

Related: docs/memory/ui/picker-remaining-screens.md, docs/memory/platform/image-settings-and-product-upload.md
