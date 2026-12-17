---
name: sketch-new-design-key
description: Where an unsaved new design keeps its sketch (pg_proto_sketch_new_<token>, token in the address), the starts' hand-over, the move on save, the drop on Exit
---

## Where does a new design keep its sketch before its first save?
- In `localStorage` `pg_proto_sketch_new_<token>`, its own. The token is the time in base 36 and six random characters (`_sdSketchNewToken()`, pure); it stands in the address as `?sketch=`, so a reload finds the same sketch.
- The next new design makes another token and starts with no sketch. Before, every new design shared `pg_proto_sketch_new`, so a sketch of a design abandoned before its first save showed in the next one.
- The code: `SD_SKETCH_NEW`, `_sdSketchNewId()`, `_sdSketchStoreKey()` in `assets/js/style_designer.src.js`. The token is settled the first time the sketch is read.

## How do the Canva and "Describe it" starts hand their pages over?
- They write `pg_proto_sketch_new` (`designer_canva.js`, `designer_describe.js`) and open the design. The design takes it under its new token only when it was opened by such a start (`sdDesign.autoSketch`) and the token is new, then removes it. A reload (token in the address) or a plain new design never takes it.

## When is it moved or removed?
- The first save moves it to `pg_proto_sketch_<style id>` (`_sdSketchAdopt()`).
- Leaving an unsaved design with "Exit" or by closing its last tab drops it (`_sdSketchNewDrop()` in `_pgExit()` and `_pgLeaveEmpty()`). A browser tab closed without them leaves it.
- When a new design settles its token, every other `pg_proto_sketch_new_*` key older than 7 days, or with a token that is not one, is removed (`_sdSketchNewStale()`, pure).

## How is it checked?
- PR #16111. `tests/designer_sketch_test.php` (`test_designer_sketch_new_design_key`) runs the token, the stale check, the hand-over, a reload, a plain new design, the save's move and the drop in Node with a stand-in storage. Not run in a browser.
