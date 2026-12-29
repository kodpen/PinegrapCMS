---
name: image-editor-drop-frames-hunt
description: Artifact Canvas dropped files and frames hunt (#17425): tile drag left file drops to the browser, Files tile on a frame, the photo move, Workspace frame, Image tool refusal
module: image_editor
---

## Why did a file dragged in from the desktop open in place of the page?
- `bindDrop()` (`pg_image_editor_artboard.js`) skips a drag started inside the window (a panel tile) and heard its end on the window only. A tile dropped on the stage redraws the panel first, so the tile's `dragend` never reached the window: every later file was left to the browser, which opened it in place of the canvas.
- Now the dragged node itself is listened to for its `dragend` (once), and any drop on the window ends the drag.

## Does a picture from Files dragged onto a frame fill it?
- Yes. `frameUnderTile()` (`pg_image_editor_frames.js`) finds the frame under the live `tileDrop`; `addFilePicture()` fills it and takes the drop point. Before, the tile lay over the frame as a new layer, while a file dropped there filled it.
- A free photo dragged onto a frame fills it too, with its credit (`image-editor-openverse.md`).

## Why did "Move the photo" not move it?
- Select's press inside the frame noted `frameDrag` but left the core's `this.drag` unset; `onMove()` and `onUp()` of the core hand a move and the release to the tool only while it is set. The press now sets `{ kind: 'frame-photo' }`; the release, Escape, Done and a changed selection clear it (`photoDragEnd()`).

## How is a frame filled where Files cannot be listed?
- With a callback save (the Workspace) the frame's Choose a picture, Replace picture and its double press open the Image tool, whose "Choose an image from this computer" fills the frame (`filesReachable()` also counts `M.pictureTool()` giving `image`). Before, only a drop filled it, which a touch screen cannot make.
- The frame's note still says "or choose one from Files" there (`frameNote`, `includes/fn/image_editor.php`).

## What does the Image tool say about a picture it cannot open?
- `pickPictures()` says `importBroken` ("{name} cannot be opened as a picture.") as Import, a drop and a paste do; before, an iPhone's HEIC added nothing in silence.
- A HEIC photo is told what to do with it on every way in (`importSays()`, `M.heicFile()` by type or name, the sentence of `pg_image_heic_refusal()`, #23087). Browsers but Safari give it no type, so Import said only what it takes ("pictures") and the Image tool nothing at all.

## What read clean?
- `includes/fn/image_editor_drop.php` (the address's name, kind, gates and refusals), `M.dropAddress()` and `dropUrl()`, `dropFiles()` with a frame noted and forgotten, `dropSiteFile()`, the drop sign and its frame outline, `setBoard()` and the board's handles, the sticker part's Files list.

## Where are the tests?
- `tests/image_editor_drop_test.php` (`..._drop_after_inner_drag`, `..._image_pick_says_refusal`), `tests/image_editor_frames_test.php` (`..._tile_dropped_on_frame`, `..._photo_moves_through_the_stage`, `..._choose_without_files`).
- Sandbox (2026-12-21), a blank canvas with a callback save at 1440 and 390 px, light and dark: a frame's Choose a picture filled it from this computer, a mouse drag moved its photo, and a file dropped after a sticker tile's drag became a picture layer.
