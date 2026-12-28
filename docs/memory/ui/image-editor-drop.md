---
name: image-editor-drop
description: A file dropped anywhere on the Artifact Canvas window (CD1 #16231): what every drop keeps, listeners on the dialog, dropEffect none, the drop sign, a picture under the pointer, a frame filled
module: image_editor
---

## What holds for every drop and paste?
- Owner (2026-12-18): a dragged or pasted picture, video or sound becomes a layer within the person's rights (`workflow/decisions-made-panel-22.md`). CD1 #16231 a file, CD2 #16247 an address (`image-editor-drop-address.md`); untried: there.
- One way in: a file goes through `importFile()` (Import's kinds, checks, uploads, refusals). No schema, no new layer kind.
- Only where the person may change the canvas (`dropOpen()` below); a site item through the gates of Import's own lists; a video or a sound needs Files as an Import does.
- No sign on a touch screen, where nothing is dragged in: Import and paste stay.
- The sign follows the side panel's drawing (`image-editor-panel-drawing.md`, lines 26 to 28); where the two differ the drawing wins.

## Where does the canvas take a dropped file?
- Anywhere in its window: `bindDrop()` (`pg_image_editor_artboard.js`) listens on the editor's `dialog`, not the stage, so a file dropped on the rail, the panel or the top bar is taken too.
- Every file drag over the window has its default prevented, so the browser never opens the file in place of the page (the Workspace has no page-wide guard). While the canvas cannot take it `dropEffect` is `none` and no `drop` comes.
- Which drags: `M.dropTakes(types)`, a type list holding `Files`. Dragged text or a link is left to the browser.
- When: `dropOpen()`: ready, not saving, not failed, no New image dialog (`board.dialog`), no box open (`confirmBox`), not the Languages view (`lv`).

## What shows while a file is dragged over it?
- `div.pgie-dropsign`, last child of `div.pgie-body` (now `position: relative`): a 7 % `--pgie-sel` veil, a 2 px dashed frame 6 px inside, `pointer-events: none`; the stage stays in sight.
- Its card `div.pgie-dropcard`, 24 px from the top, centred: the drop icon, "Drop to add as a layer", a rule, "Pictures, SVG, video or sound". Under 600 px the kinds are left out.
- Over a photo frame (`dropFrameUnder()` in `pg_image_editor_frames.js`) the frame gets a 2 px `--pgie-sel` line (`div.pgie-dropframe` in the stage) and the sentence reads "Drop to fill the frame".
- Shown from the first `dragenter` until the drag leaves (enters and leaves counted, no timer) or is dropped. The sentence is said once a drag through `span.pgie-dropsay` (`role="status"`, visually hidden).
- Architect (2026-12-18): the sentence's weight is 650, not the drawing's 600; under 600 px the kinds stay hidden. Both are the rule.
- The dashed frame runs round the stage and the panel, clear of the rail (`dropFrameRoom()`, CD3 #16269).

## Where does a dropped file land?
- Each file goes through `importFile()` in its order (`dropFiles()`), so kinds, checks, uploads and refusals stay Import's (`ui/image-editor-import.md`); one undo step a file.
- A picture (animated: a clip): `dropFiles()` hands `addPicture()` a spot (`dropSpot`, read at its start), and `M.dropPlace()` puts it centred on the pointer, each next picture of the drop 24 screen px right and down, moved back inside what the stage shows of the document; one larger than that is centred on it. Size as Import (at most 60 %).
- Dropped off the stage (rail, panel, top bar): the middle of what the stage shows, the same steps. Several pictures chosen (Import, the Image tool) or pasted go the same way (`dropFiles(files, null)`, #23087): before, they lay exactly on each other and only the last was seen.
- On a photo frame: `frameDropAt()` notes the frame before the files and the first picture fills it, as before; the others are layers.
- An SVG, a video and a sound land as Import places them (a sound at the playhead).

## Where are the tests?
- `tests/image_editor_drop_test.php`: `M.dropTakes()`, `M.dropPlace()` (centre, edge, steps, off the stage, zoomed in, larger than seen), the window's listeners and gates, the frame, the words.

