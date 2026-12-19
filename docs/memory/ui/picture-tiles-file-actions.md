---
name: picture-tiles-file-actions
description: A picture's file actions on the Pictures card (PT4, #13005): Edit in Artifact Canvas, Optimize/Optimized, Scale down to the product ceiling, Rotate; api.php picture_file and its File Manager gate
module: picture_file_actions
---

## Which file actions does a picture's menu have?
- After View: "Edit in Artifact Canvas" (the owner's one label for every door to the canvas, `image-editor-edit-label.md`; the drawing's "Edit picture" yields to it), then "Optimize" with "not yet" at its right, or the greyed "Optimized" with a tick once done; "Scale down to N px"; "Rotate left", "Rotate right".
- Order and states: `pure.entries()` in `pg_pics_menu.js`; a key starting with `~` is greyed (`disabled`), skipped by the arrow keys.
- Shown only on a file the person may edit (`data-pg-edit="1"`); left out on a deleted file; greyed on a picture kept as an address (Scale down left out: no size).
- A kind the engine cannot take (SVG): Optimize and the turns greyed, no Scale down; `pure.engineTypes` twins the server's lists (tested).
- Scale down only when the long edge is above the shop's product ceiling (`image_product_max_dimension`, printed as `data-pg-ceiling` on `#pg_pb_image_drop`), behind a look A `pgConfirm()`: the file gets smaller on every page that shows it.

## Where does the edit right come from?
- Stored pictures: `pg_pb_picture_editable()` (edit rights on the file's folder, Designer for a design file), into `pg_pb_picture_facts($image, $row, $may_edit)['edit']`.
- A pick or an upload (`pgPicsTile()`): marked editable, since the picker lists only folders the person may edit and an upload went into one; a design file a Manager picked is refused by the endpoint and the line says "Access denied".

## What does the endpoint check and answer?
- `api.php` action `picture_file` (`pg_panel_picture_file()`, `includes/panel/explorer.php`, exempt, token, write): `do` (optimize, scale, rotate_left, rotate_right, facts), `name` (the tile's stored name).
- Gate, in order: the session in JSON, `validate_token()`, then `pg_picture_file_refusal()` (pure): an address, a name without a files row, an ERP document, a file in the Recycle Bin, no edit right on its folder, a design file below Designer. What the File Manager refuses is refused here.
- Optimize is `optimize_image($id, 'optimize')`; Scale down `optimize_image($id, 'resize', array('max_dimension' => ceiling, 'resize_trigger' => ceiling))` (the new `$limits`; without them the File Manager's 2560/1920 settings hold). `optimize_image()` also answers bytes before and after, width, height, changed. Scale down within the ceiling, the lock and the version: `picture-file-actions-hunt.md`.
- A turn is `pg_file_rotate_quarter()`, once Edit File's own branch: engine turn at the file's own JPEG quality, size and pixel size written, `optimized = 0`, audit and log.
- The answer (`pg_picture_file_answer()`, pure): the row read again as facts, `changed`, bytes before and after, `version` (its timestamp).

## What does the card do with the answer?
- `runFileAction()` (`product_builder.js`): the tile dimmed (`aria-busy`), "Working on …"; then the facts go onto the data-pg-* attributes and the picture is asked for again with `?v=<timestamp>` on the picture and its thumb (files are cached for a week).
- The line (`pure.said()`): "… optimized. 2.8 MB → 640 KB", "… scaled down to W × H px." with the weights, "… is already as small as we can make it.", "… turned left/right.", or the server's refusal.
- Edit in Artifact Canvas opens `image_editor_edit.php?file_name=` in a new tab; back on the screen, each tile sent there reads its facts (`do: facts`) and, if its timestamp moved, its picture.

## How is it pinned?
- `tests/picture_file_actions_test.php`: the gate per refusal, the handler's order, the answer's facts, the turn's refusals, the ceiling. `tests/product_picture_tiles_test.php`: the entries by state and ceiling, the line's sentences, the edit right on the tile.

Related: docs/memory/ui/picture-tiles-menu.md, docs/memory/platform/image-optimize-messages.md
