---
name: image-editor-assistant-notes-seen
description: The canvas notes' numbers drawn on the picture an assistant gets, and a sent note's faded mark: placing, colours, which canvas a sent line is known to belong to, when it goes
module: image_editor
---

## How do the notes' numbers get into the picture?
- `assistExtra()` hands the picture and the rows told to `notePicture()` (`pg_image_editor_notes.js`), which draws on a copy of the flattened pixels (`assistPicFlat`: canvas and the part of the canvas they show) as the line goes. So the numbers are always the ones told beside the message.
- `picture.marks` names the notes drawn: a closed scene's note, or a layer beside the canvas, has none. The copy over 400 KB, or a browser that made no JPEG: the plain picture, no `marks`.
- `placed()`: a point gets a dot with its number beside it, never over it; an area its frame; layers a frame round them all (`M.bounds()`, so a turned layer whole), at rest. The numbers have one size in the picture (30 px high, less under 330 px), stay inside it and never cover one another.
- `painted()`: magenta with a white and a dark edge, read on a light, a dark and a magenta ground.
- Nothing else draws them: no export, version, thumbnail or "Go on" line.

## What does a press on a sent note do?
- `assistOwn()` draws each as a toggle button (`.pgie-notewent`); `noteFade()` shows the mark at 60 % where it stood, opens its scene first (as a pinned note's chip does), moves the view when it is out of sight and says it in the status line.
- It goes with the same press again, the next press elsewhere, Escape, a newer line of the talk, or when its place goes (an undo, a deletion, another scene). Focus alone and the wheel leave it.
- Layers are framed where they stand now. All deleted, or the place off the canvas's size now: "No longer on the canvas" on the chip and in the status line, nothing drawn; an undo brings it back.
- Escape is taken on the chip itself: the message's hover bar takes the first Escape of its line.
- Phone: the sheet folds to its tab row meanwhile, the focus waits on the stage and returns to the chip.

## How is a sent line known to be of this canvas?
- Sent since the canvas opened: by the marks kept with it (`noteSent`, `assistMarks()`), so a new layer with a deleted one's id is not taken for it.
- Earlier: `notes_file` equals the open file, then the scene's name and the layers' ids.
- Otherwise the row is only read, no button: another canvas's line, one sent before the first save and read after a reopening, two scenes of one name, or an open scene that had no name among several (told as '').

## Tests?
- `tests/image_editor_notes_test.php` (`_marks_in_the_picture`, `_picture_of_the_line`, `_where_a_sent_one_stood`).

Related: image-editor-assistant-notes.md, image-editor-assistant-picture.md, image-editor-assistant-line-scene.md, workspace/assistant-canvas-picture.md
