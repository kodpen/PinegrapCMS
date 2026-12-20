---
name: image-editor-assistant-steps
description: The assistant's steps on the open Artifact Canvas: an answer's operations run at once, one undo step each, rows under the answer, the quiet line with Undo
module: image_editor
---

## How do an answer's steps reach the canvas?
- Owner (2026-12-14): applied to the open canvas at once, each one undo step, nothing saved until Save; no proposal card (`workflow/decisions-made-product-234.md`).
- The answer's line carries `canvas`, the operations Pinegrap AI gave with `change_canvas` (`workspace/assistant-talk-canvas.md`). `pgAssistantTalk.mount()` takes `opts.under(item)`, a node drawn under an answer; the canvas's `assistUnder()` runs the operations the first time such an answer is drawn.
- Only an answer newer than the talk's reading (`assistSeen`) to a line this editor sent (`assistMine()`, `designer/canvas-answer-runs-on-sender-only.md`); once each (`assistJobs` by line id), at most 60 operations.

## How is one operation run?
- `M.assistApply(doc, op, asked, make)` (model section `ASSIST`) on the document as it stands now, tried on a copy first; when it can run, `editor.change()` runs it again as one undo step (view only, one `render()` at the end). `make` gives the editor's own new text (`newText()`) and shape (`newShape()`) and the layers list's names.
- `make` also gives `layout(l)` (the stage's text measure, `textLayout()`) and `svg(text)` (`svgLayer()` in pg_image_editor_svg.js, the layer Import makes, not added).
- A layer is named by id, else by the name the layers list shows. Refused, with a row: `gone` (no such layer now, also one the person deleted since), `outside` (Selection and not chosen, `M.assistAllowed()`), `locked` (all but `lock`), `nottext`, `empty`, `nofit` (no field fits the layer: "Not done: Logo does not take this change."), `noboard` (size, background or scene on a picture), `full` (scene limit). The rest go on.
- add: text (with `w` its lines wrapped between words to fit and placed by align inside the box; without, as before), shape rectangle/ellipse (filled when given a colour, `fill: "none"` an outline; no colour: the Draw tool's default), line (x, y to x2, y2, `lineBox()`), svg, image (`src`, `fileId`; `w` sets the width, the height kept to the picture; none: at most 40 % of the board, centred). A picture sent without `natural` is measured first (`workspace/assistant-talk-canvas-files.md`).
- remove, text, box (a text keeps its letters' box: only x, y, rot).
- style: colour only on a text, a drawn shape or an icon; fill a text's background or a closed shape's colour, `none` takes it away; stroke on a drawn shape, a line's box refitted; radius on rect and bubble up to `maxRadius()`; a weight snaps to the editor's weights; opacity over 1 is a percent.
- order (front, back, forward, backward), name, lock, size (the artboard's sides through `boardSide()`, layers left where they are), background (the artboard), scene (adds one after the open one and opens it).
- The outline tells a fill as its colour or `none`. Looks: `image-editor-assistant-looks.md`.

## What stands under the answer?
- The work list's rows (`pgAssistantCards.steps()`): "Moved Title", "Set the background", a refused one with an x and "Not done: Logo is locked."; labels `assistDid*` and the reasons in `pg_image_editor_strings_assistant()`.
- The quiet line `.pgie-aquiet` "2 changes applied to the canvas · Undo": Undo undoes the job's steps together (as many presses of Undo; Redo brings them back), offered only while they are still the history's last steps (the top snapshot is the job's). After it: "The changes were undone."
- Closing without Save drops the steps as it drops the person's own.

## Tests?
- `tests/assistant_canvas_steps_test.php`: the wider steps under Node. `tests/assistant_canvas_test.php`: under Node a job of steps applied, a refused one listed, one undo step each and undone together; the editor's own tests (`image_editor_*`) for keys, layers, export and Save.

Related: image-editor-assistant.md, workspace/assistant-talk-canvas.md, workspace/assistant-talk-overview.md
