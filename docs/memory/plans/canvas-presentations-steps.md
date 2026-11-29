---
name: canvas-presentations-steps
description: Plan canvas-presentations, CP1 (the scene strip as a dock of every tool, folded with one scene), CP2 (the 16:9 size and the "New presentation" doors), CP3 (outputs say what they take, the PDF row)
---

## Where is the plan?
- `canvas-presentations.md`; boards P1 to P3 of `ui/canvas-presentations-drawing.md`; the scenes today: `ui/image-editor-scenes.md`, `ui/image-editor-scenes-play.md`.

## CP1: where does the strip go? (board P1)
- Today the strip is a row of `Editor.motionDocks`, drawn only in the Animate tool (`pg_image_editor_scenes.js`). It becomes a dock of the canvas at the stage's foot in every tool; a picture's editor never has it.
- Its head: "Scenes · {n}" and a fold button. A card: thumbnail, number, name, a "…" button; the open scene outlined; last "Add a scene" (not drawn at `SCENE_MAX`).
- One scene: the strip is one slim row, "1 scene" and "Add a scene". Two or more: unfolded. A person's fold is kept in the browser (a key of the editor's own) and wins over both.
- A press on a card opens that scene. The "…" menu: Duplicate, Move earlier, Move later, Delete, the actions of today's scene panel, each one undo step. Dragging a card with a mouse or pen reorders as today; a finger scrolls.
- In the Animate tool the strip also shows each scene's duration and the transition button between two cards, and the scene panel is as today. In the other tools neither is drawn.
- Phone: the strip under the stage, scrolling sideways; in the Animate sheet it keeps its first place.
- The strip is drawn again on a whole render only (`sceneStamp`), as today.

## CP1: tests and screen check
- `tests/image_editor_scenes_test.php`: folded or not by scene count and the kept choice; the menu's four actions give what the panel's give; the strip offered on a canvas in each tool and never on a picture.
- Sandbox: a canvas of 1, 2 and 12 scenes in Select, Text and Animate; 1,440 and 390 px, light and dark; add, duplicate, reorder, delete down to one, undo. Memory: `ui/image-editor-scenes.md`.

## CP2: the size and the doors (board P2)
- `M.BOARD_PRESETS` gains `presentation`, 1920 by 1080, first in the list; its label "Presentation (16:9)".
- The File Manager's New menu (`view_folders.php`): "New presentation" after "New image", shown where "New image" is. A channel's insert menu (`workspace.js`): "New presentation" after "New canvas", where that is offered.
- Both open the canvas as their neighbour does, with one more word in the open options: the New image dialog (`openNewImage()`) then has the title "New presentation", the presentation size chosen, the name "Untitled presentation", and a canvas made from it opens with the strip unfolded.
- "Open a design file" from this dialog: the pages window has "scenes of one canvas" chosen (`ui/image-editor-design-file.md`).
- The saved file is a canvas as any: nothing in it says "presentation".
- Tests: the preset and `boardPreset()`; the dialog's title, size and name by the option; the labels. Sandbox: both doors, a deck of three scenes made and saved, 1,440 and 390 px. Translations with `tools/tr_add.php`, the Turkish words the drawing's.

## CP3: outputs say what they take (board P3)
- The menu that holds "Export settings…" gains "All scenes as a PDF…" under it, on a canvas with two scenes or more: it opens Save animation with PDF chosen. No second PDF writer.
- A still picture made from a canvas with two scenes or more (Save, Save a copy, the export's result, a download) says once, where that output shows its result: "The picture is scene {n} of {total}. For all of them: All scenes as a PDF.", the last words a button to that row's action.
- One scene: no row and no note.
- Tests: the row offered by scene count; the note's numbers; the PDF dialog opened on PDF. Sandbox: a canvas of 5 scenes saved as a picture from scene 3, the PDF made and its pages counted. Memory: `ui/image-editor-export.md`, `ui/image-editor-present.md`.

Related: docs/memory/plans/canvas-presentations.md, docs/memory/plans/canvas-presentations-steps-2.md
