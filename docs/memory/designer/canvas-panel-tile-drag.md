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
- A drop on the stage sets `tileDrop` `{ at, until }` and presses the tile. Its own click handler runs, so the kinds, checks, credit and undo step stay the same as a click.
- `addLayers()` takes `tileDrop` once and centres the added layers' box on the point with `dropPlace()`, kept inside what the stage shows. An erased or adjusted area (a `fixed` type) is not moved.
- The drop waits 30 s (`TILE_WAIT`) because a free photo's full size is fetched first. A trusted click on any tile clears it. A Free photos press refused while another photo loads clears it too, so a later paste is never moved.
- A tile dropped off the stage adds nothing. A busy or disabled tile does not drag. No drop sign shows for a tile; the copy cursor does.

## Why is a picture added in the Photos mode selected now?
- Before this change the Photos mode had no press handler and was not in `Editor.selectTools`. `addLayers()` selected the new photo, but no box or handles were drawn, and a click on the photo did nothing.
- `pg_image_editor_openverse.js` now adds `photos` to `Editor.selectTools`, and `Editor.pointers.photos` is `Editor.pointers.select`, as for the Sticker tool. A click selects, a drag moves, the box selects, and the selection bar shows. The mode stays Photos.

## Where are the tests?
- `tests/image_editor_tile_drag_test.php` runs under Node. It checks that the Photos mode is a select tool whose press selects or clears, that a photo added there is selected, and that a drop centres the layer once (an expired drop places nothing).
- Sandbox (2026-12-19): with Openverse's answers stubbed, a free photo and a sticker were dragged onto the stage. Each landed under the pointer, selected, and a later click on the photo selected it again.
