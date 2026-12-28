---
name: image-editor-assistant-notes
description: The notes pinned on the Artifact Canvas for the assistant, the editor's side: the floating bar, marks, note box, chips above the writing box, what is refused before sending, session storage
module: image_editor
---

## Where is it?
- Part `notes` (`assets/js/pg_image_editor_notes.js`, bundled after `assistant`, whose methods it wraps), labels `pg_image_editor_strings_notes()`, rules under "The notes pinned for the assistant" in `pg_image_editor.src.css`. Its pure functions are `PgImageEditor.parts.notes`, not the model's.
- Shown while the Assistant tab is (`notesOn()`): not while cropping, recording, in the language view or with a phone's sheet shut.

## What does a person do?
- Bar at the stage's bottom middle (`.pgie-notebar`): "Pin a note" (a press), "Mark an area" (a drag, cut to the canvas), "Note on selection", the count, "Remove all". One press of a button places one mark. At 20 notes the three are disabled. A fitted canvas stands clear of the bar (`noteInset`, `stageSize()`).
- A new mark opens its box: Enter or "Done" confirms, Escape takes a mark with no words away and leaves earlier words as they were, a press elsewhere keeps the words. Past 500 characters nothing is cut: the count turns red and "Done" is disabled.
- A mark is dragged and stays on the canvas; one on layers goes where they go. A press opens its box.
- Keyboard: a bar button pressed by a key places in the middle of what shows; on a mark the arrows move it (Shift 10 px), Alt with an arrow sizes an area, Delete removes the note. Delete on a mark, a chip or the bar never reaches the chosen layers.
- Two fingers, Space and the wheel move the view while placing.
- Phone (under 600 px): the talk leaves the canvas a strip, so while a mark is placed or its box is open the sheet folds to its tab row; a chip opens its note's box. The selection's bar gives its place to the notes' bar there. On a stage lower than the bar (the scenes unfolded too) the bar shows its labels alone (`barPlace()`, #22595; its icons were cut).

## How does a line carry them?
- `notesTold()` → `M.assistOutline(doc, {notes})`: scope `canvas`; past 200 layers those with a note go first, in their own order. `layer` is the topmost one under the middle when sent (a locked one too), left out for a scene that is not open.
- The talk's hooks (`pg_assistant_talk.js` opts): `adds` (notes are enough for a line with no words), `stops` (why it cannot go: said with "Try again", message and notes stay), `extra(goOn)`, `own` (the sent line's notes, read only). Other places' talks (panel, Workspace, Studio) show the line's words "3 notes on the canvas" without the list.
- `noteStops()` refuses what the server would, and one more: a pin on a closed scene that shares its name with another, as scenes are told by name.
- Once sent the notes that went leave the canvas; one changed while the line was under way stays.
- Their numbers on the picture: `image-editor-assistant-notes-seen.md`.

## Why does a note never reach the design?
- It lives in `editor.pins`, not in the document: no `change()`, so no undo step, version, save, export or thumbnail. The marks are DOM beside the frame.
- Scenes and layers are known by `assistMarks()`' numbers, not ids: a new layer with a deleted one's id is not the noted one, and Undo brings the note's layer back.

## Where are unsent notes kept?
- `sessionStorage` `pgie.notes.<person id>.<file id>` (`pgImageEditorConfig.assistant.who`). A canvas never saved keeps none past its closing; its first save takes them along.

## Tests?
- `tests/image_editor_notes_test.php`.

Related: image-editor-assistant-notes-seen.md, image-editor-assistant.md, image-editor-assistant-line-scene.md, workspace/assistant-talk-canvas-notes.md
