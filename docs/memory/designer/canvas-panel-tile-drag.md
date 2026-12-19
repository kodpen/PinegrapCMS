---
name: canvas-panel-tile-drag
description: Artifact Canvas: a side panel tile (Free photos, site pictures, stickers, elements, picture frames) dragged onto the stage lands at the drop point; the Photos mode selects like Select
module: image_editor
---

## Which tiles can be dragged onto the stage?
- Every side panel tile that adds a layer when pressed: Free photos (`.pgie-ovtile`) and the site's pictures (`.pgie-stkfile`), stickers (`.pgie-stb`), elements and picture frames (`.pgie-elb`). The list is `DRAG_TILES` in `pg_image_editor_layers.js`.
- Owner report (2026-12-19): a free photo could only be clicked in, not dragged. `bindDrop()` (`pg_image_editor_artboard.js`) skips every drag that starts inside the window, so nothing took the tile.

## How does a dropped tile add its layer?
- `bindTileDrag()` (`pg_image_editor_layers.js`, bound from a view hook once the panel and stage exist) makes a tile draggable when the pointer comes over it. A tile drawn later, such as a search answer, needs nothing of its own.
- A drop on the stage sets `tileDrop` `{ at }` and presses the tile. Its own click handler runs, so the kinds, checks, credit and undo step stay the same as a click. `tileDrop` lives only during that press: the drop handler clears it right after `tile.click()`.
- A tile that adds at its press (stickers, elements, picture frames) lands through `addLayers()`, which takes the live `tileDrop` and centres the added box on the point with `dropPlace()`, kept inside what the stage shows. An erased or adjusted area (a `fixed` type) is not moved.
- A tile whose layer comes after a load (Free photos' `placeOpenverse()`, the site's pictures' `addFilePicture()`) takes the point at its press with `takeTileDrop()` and hands it to `addLayers(list, 0, drop)`. A new async tile kind does the same; one that forgets lands in the middle, never on a stale point.
## Why does the drop no longer wait 30 s? (#16766)
- Before, the drop waited 30 s (`TILE_WAIT`) for any `addLayers()`. A dropped tile whose picture failed to load left it alive, so the next Duplicate (Ctrl+D) or Paste landed on the failed drop point instead of +10 px.
- Now a refusal (a photo already loading, a sticker swapped into a placed glyph), a failed load or a cancel leaves nothing, and a Duplicate made while a dropped photo loads keeps +10 px while the photo still lands on its drop point.
- A tile dropped off the stage adds nothing. A busy or disabled tile does not drag. No drop sign shows for a tile; the copy cursor does.

## Why is a picture added in the Photos mode selected now?
- Before this change the Photos mode had no press handler and was not in `Editor.selectTools`. `addLayers()` selected the new photo, but no box or handles were drawn, and a click on the photo did nothing.
- `pg_image_editor_openverse.js` now adds `photos` to `Editor.selectTools`, and `Editor.pointers.photos` is `Editor.pointers.select`, as for the Sticker tool. A click selects, a drag moves, the box selects, and the selection bar shows. The mode stays Photos.

## Where are the tests?
- `tests/image_editor_tile_drag_test.php` runs under Node. It checks that the Photos mode is a select tool whose press selects or clears, that a photo added there is selected, and that a drop centres the layer once, that a failed free photo or site picture drop leaves no point for the next Duplicate, and that a Duplicate during a dropped photo's load keeps +10 px (#16766).
- Sandbox (2026-12-19): with Openverse's answers stubbed, a free photo and a sticker were dragged onto the stage. Each landed under the pointer, selected, and a later click on the photo selected it again.
