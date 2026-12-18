---
name: image-editor-drop
description: A file dropped anywhere on the Artifact Canvas window (CD1): listeners on the dialog, dropEffect none when it cannot take one, the sign, a picture under the pointer, a frame filled
module: image_editor
---

## Where does the canvas take a dropped file?
- Anywhere in its window: `bindDrop()` (`pg_image_editor_artboard.js`) listens on the editor's `dialog`, not the stage, so a file dropped on the rail, the panel or the top bar is taken too.
- Every file drag over the window has its default prevented, so the browser never opens the file in place of the page (the Workspace has no page-wide guard). While the canvas cannot take it `dropEffect` is `none` and no `drop` comes.
- Which drags: `M.dropTakes(types)`, a type list holding `Files`. Text or a link dragged from a page is left to the browser (a text field keeps its drop).
- When: `dropOpen()`: ready, not saving, not failed, no New image dialog (`board.dialog`), no box open (`confirmBox`), not the Languages view (`lv`). Before CD1 only the stage listened (`ui/image-editor-import.md`).

## What shows while a file is dragged over it?
- `div.pgie-dropsign`, last child of `div.pgie-body` (now `position: relative`): a 7 % `--pgie-sel` veil, a 2 px dashed frame 6 px inside, `pointer-events: none`; the stage stays in sight.
- Its card `div.pgie-dropcard`, 24 px from the top, centred: the drop icon, "Drop to add as a layer", a rule, "Pictures, SVG, video or sound". Under 600 px the kinds are left out so the sentence stays whole.
- Over a photo frame (`dropFrameUnder()` in `pg_image_editor_frames.js`) the frame gets a 2 px `--pgie-sel` line (`div.pgie-dropframe` in the stage) and the sentence reads "Drop to fill the frame".
- Shown from the first `dragenter` until the drag leaves (enters and leaves counted, no timer) or is dropped. The sentence is said once a drag through `span.pgie-dropsay` (`role="status"`, visually hidden).
- The sentence's weight is 650, not the plan's 600: `tools/check_look.php` takes only 400, 500, 550 and 650.

## Where does a dropped file land?
- Each file goes through `importFile()` in its order (`dropFiles()`), so kinds, checks, uploads and refusals stay Import's (`ui/image-editor-import.md`); one undo step a file.
- A picture: `dropFiles()` hands `addPicture()` a spot (`dropSpot`, read at its start), and `M.dropPlace()` puts it centred on the pointer, each next picture of the drop 24 screen px right and down, moved back inside what the stage shows of the document; one larger than that is centred on it. Size as Import: at most 60 % of the canvas.
- Dropped off the stage (rail, panel, top bar): the middle of what the stage shows, the same steps.
- On a photo frame: `frameDropAt()` notes the frame before the files and the first picture fills it, as before; the others are layers.
- An SVG, a video and a sound land as Import places them (a sound at the playhead).

## Where are the tests?
- `tests/image_editor_drop_test.php`: `M.dropTakes()`, `M.dropPlace()` (centre, edge, steps, off the stage, zoomed in, larger than seen), the window's listeners and gates, the frame, the words.
