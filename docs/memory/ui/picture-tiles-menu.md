---
name: picture-tiles-menu
description: A picture's menu on the Pictures card (PT3): facts printed with each tile, entries by state, View, Replace, Show in File Manager (?file=), Address and File is gone marks, phone sheet
---

## Where are a tile's facts?
- Printed with the tile as `data-pg-state` (`file`, `address`, `gone`), `data-pg-id`, `-folder`, `-w`, `-h`, `-bytes`, `-type`, `-opt`, `-edit`; a value it lacks is left out. No request per tile.
- Stored pictures: `pg_pb_picture_rows()` reads the files rows in one query (a size not measured yet is measured once, `pg_file_image_dimensions()`); `pg_pb_picture_facts($image, $row)` (pure) makes them. A name without a row is `gone`; a whole address is `address`.
- A pick: `pictureItems()` (`pg_ckeditor_picker.js`) keeps the item's folder, size, width, height, type and `optimized` (added to `pg_picker_item()`); `software_image_picker()` hands them on as `facts` to `pgPicsTile()`.
- An upload: `pg_file_store_upload()` answers `folder` and `optimized` beside width, height, size and type; `placeBatch()` hands the file on as `facts`.

## What is in the menu?
- `assets/js/pg_pics_menu.js` (`window.pgPicsMenu`, no bundle), printed with the card by `pg_pb_render_image_picker()` with the picture viewer (`_pg_lightbox_assets_once()`). It draws; `runPictureMenu()` in `product_builder.js` acts.
- Opened by the three dots (`.pg-pic-menu`, between the grip's bar and Remove) or a right click on a tile. Head: the name and "W × H px · weight · kind" (`pure.factsLine()`).
- Entries (`pure.entries()`): Make cover (not on the cover), View (not on a gone file), Replace…, Show in File Manager (only a file), Remove from product; the file actions after View: `picture-tiles-file-actions.md`. On a product "Alt text" too.
- Make cover and the moves keep the focus on the tile's dots; Remove is the card's Remove with Undo.
- View opens `pgLightbox` over the card's pictures (gone ones left out) from this one.
- Replace… opens the picker for one picture; the new tile takes this tile's place. One already on the product is shaken where it stands and nothing changes. It clears `pickerTarget` first: after a variant strip's Choose from Files the pick otherwise went into that strip and the card's tile stayed.
- Show in File Manager opens `view_folders.php?folder=F&file=ID` in a new tab, so nothing typed on the product is lost; `?file=` chooses the file once its folder is listed (`pendingSelect`).

## How do the keys and the phone work?
- Enter on the dots opens it with the focus on the first entry; the arrow keys, Home and End walk it; Escape closes it back on the dots; a press outside closes it.
- Tab puts the focus on the dots, then moves on (#17421, `tests/picture_menu_keys_test.php`); so do the new-tab entries. A second press on the dots closes it.
- Its keys listen on the window's capture phase and stop there: Bootstrap binds its `.menu` keys on the document's capture phase, and ArrowDown skipped an entry (as the bell's row menu, `pg_bell_menu_key()`).
- The tile whose menu is open has the accent ring (`.is-menu`).
- Below 576 px the menu is a sheet from the foot of the screen over the scrim (`.pg-pics-menu-sheet`), rows 44 px, and adds Move earlier and Move later where there is room. The grip and Remove are hidden there: the dots always show, and a tile is carried after a 250 ms hold (`delayOnTouchOnly`), so a swipe still scrolls.

## Which marks are drawn?
- "Address" (`.pg-pic-mark-address`, link icon) on a picture kept as its address, in both twins.
- "File is gone" (`.pg-pic-mark-bad`) on a stored name whose files row was deleted (`ui/deleted-picture-fallback.md`): the tile draws `.pg-pic-gone` (image icon) in place of a broken picture; the name is still posted, so a Save changes nothing.

## How is it pinned?
- `tests/product_picture_tiles_test.php`: the facts of a present file, a missing file, an outside address; the tile's attributes and marks; the entries by state and the facts line run in node.

Related: docs/memory/ui/picture-tiles-card.md, docs/memory/ui/picture-tiles-upload-undo.md
