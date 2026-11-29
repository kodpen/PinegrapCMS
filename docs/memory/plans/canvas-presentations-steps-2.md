---
name: canvas-presentations-steps-2
description: Plan canvas-presentations, CP4 (Present's bar, the play options kept in the canvas document), CP5 (a canvas of several scenes as the Slides view outside the editor), CP6 (close-out)
---

## Where is the plan?
- `canvas-presentations.md`; CP1 to CP3: `canvas-presentations-steps.md`; boards P4 and P5 of the drawing; Present today: `ui/image-editor-present.md`.

## CP4: the bar (board P4)
- `.pgie-present` gains a bar at its foot: Previous, "{n} / {total}", Next, Play or Pause, Options, Close, each a named button. It hides after the pointer rests three seconds, returns on a move, a key or a touch, and never hides while one of its buttons has the focus.
- A tap on the scene still goes on; a tap on the bar does not. Keys as today, and `P` plays or pauses.

## CP4: the options
- Kept in the document as `doc.present`: `auto` (bool), `stay` (`scene`, or 5, 10, 20, 30 seconds), `loop` (bool). Absent means off, the scene's own time, off. `pg_image_edit_validate()` takes it only with an artboard and only these values; a canvas without it saves as today.
- The card "Options" opens from the bar: "Play automatically", "Time on each scene" (The scene's own time, 5 s, 10 s, 20 s, 30 s), "Back to the start at the end". A change is a change of the document: it is saved with the canvas's next save, one undo step.
- Playing: a scene plays its motion, holds for the time chosen (its own duration when "the scene's own time", never under 2 s), then goes on with its transition. At the last scene it stops, or starts over with "Back to the start".
- With `auto` Present starts playing when opened. With `prefers-reduced-motion: reduce` it never starts by itself: scenes are drawn at rest and Play moves on by the time chosen.
- Pure in the model's `PRESENT` section: a scene's stay, the next scene with and without loop, whether to start. A thin line on the scene's lower edge shows the time left.

## CP4: tests and screen check
- `tests/image_editor_present_test.php`: the stay for each choice, the end with and without loop, the start under reduced motion, the validator's cases, the labels.
- Sandbox: a canvas of 5 scenes, each option, saved and reopened; keys and touch; 1,440 and 390 px.

## CP5: outside the editor (board P5)
- A canvas whose document has two scenes or more opens, in the file window, Quick Look and a channel's Preview, as the Slides view of `platform/office-pptx-slides-preview.md`: thumbnails, the chosen scene, the count, keys. One scene: as today.
- The scenes come from the canvas's own document through the door that gives it today (`workspace_canvas_picture.js`'s read), each scene as `M.sceneView()` gives it; no new store and nothing rendered on the server.
- Its head holds "Present" (the preview's Present of `platform/office-pptx-present.md`, which follows `doc.present`) and, for a person who may edit the canvas, "Edit in Artifact Canvas".
- A channel's canvas card with two scenes or more: its picture is the first scene, with the pill "{n} scenes" and "Present". A joined card (`workspace/canvas-card.md`) keeps its parts; the pill goes on its drawing part.
- The readers' checks are not touched.
- Tests: the view chosen by scene count; the scenes' documents from one canvas document; the card's pill. Sandbox: the file window, Quick Look and a channel with a canvas of 1 and of 5 scenes; Present from each; 1,440 and 390 px.
- If a preview's door gives only the picture and not the canvas's document, the step stops and asks the architect: a new door is not the worker's choice.

## CP6: close-out
- `ui/image-editor-scenes.md` (the strip's place and fold), `ui/image-editor-present.md` (the bar, `doc.present`, the PDF row), a new `ui/canvas-presentation-doors.md` (the size, the doors, the Slides view of a canvas); the drawing stays.
- The PR says in one paragraph how a presentation is made, played and handed on (`workflow/user-docs-pages.md`).
- Deleted: this plan's three files.

Related: docs/memory/plans/canvas-presentations.md, docs/memory/plans/canvas-presentations-steps.md
