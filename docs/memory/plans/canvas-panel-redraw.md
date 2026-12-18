---
name: canvas-panel-redraw
description: Plan (owner 2026-12-18): the Artifact Canvas's side panel redrawn with its own parts (tab line, mode bar, tiles, own slider, number field, ruler, foot bar); steps CP1-CP6
priority: 6
---

## What is it for?
- Owner (2026-12-18, agent channel messages 3414 and 3417): the side panel is "not bad" but does not feel modern; he said yes to the drawing (`workflow/decisions-made-panel-23.md`).
- The drawing: `ui/image-editor-panel-drawing/`, read through `ui/image-editor-panel-drawing.md`. Each numbered line ends in the step that builds it.
- What dates the panel is its parts, not its layout: stacked grey boxes, a mode picker and pills that wrap, the browser's own range input, framed number boxes, buttons that end mid-flow.

## What holds for every step?
- Nothing a control does changes: tools, modes, the order of the controls, keys, words, the panel's 304 px, the phone's bottom sheet, the `--pgie-*` colours, what a document stores. A step that must change one of these asks the architect.
- The parts are the core's, built once in CP1: a later step uses them and adds no look of its own. A part a panel needs and the kit lacks is asked of the architect, not invented.
- The parts' rules are the drawing's `board.css` (under "The panel's new rules"), copied as they are. The parts in words, and how a panel that was not drawn is turned: `plans/canvas-panel-redraw-screens.md`. Where they differ the drawing wins.
- A slider keeps its `input[type=range]` (keys, screen reader, one undo step a drag); only its look and its one-line row are new.
- A step edits its own tools' files and their sections of `pg_image_editor.src.css`. The core and the stylesheet's Panel controls are edited by CP1 and CP3 only; another step names a core edit in its PR body and keeps it small.
- New words only where the drawing marks "yeni"; through the editor's strings, Turkish by `tools/tr_add.php`.
- A step opens the canvas on a sandbox (a photo from the File Manager, a blank canvas, a text layer), both themes, at 1280 px and a phone's width, and ticks each number of its step in its "Screen check".

## The steps (claim as `[plan:canvas-panel-redraw] CP1 — …`)
A `free` line with a condition is given out once it holds. CP2 to CP5 touch different files and may run side by side.

- CP1 (L) `free`: the parts and Crop. In the core (`pg_image_editor.js`) and Panel controls: the three tokens and the nine parts of the screens file, each with the states of board 7; the panel's frame (tabs, mode bar, no title row) for every tool; the Crop panel (`_crop.js`). Lines 1 to 9 and 20 to 25.
  - Pure: the slider's fill from 0, the number field's drag and step, the ruler's angle; tests `tests/image_editor_panel_test.php`. Memory: `ui/image-editor-panel-parts.md`.
- CP2 (M) `free` after CP1: Adjust (`_adjust.js`, lines 10 to 12) and Select's panel (`_layers.js`: arrange, align and distribute as icon rows, opacity as a slider row).
- CP3 (M) `free` after CP1: the Text panel (`_text.js`, `_textstyles.js`, `_fonts.js`), lines 13 to 19; the core's colour control (`swatches()`, `_colors.js`) becomes the two-row control of line 15 for every panel.
- CP4 (M) `free` after CP1: Draw, Sticker, Frame, Elements, Tabler, photo frames, Redact, Area, Vector, shape builder, outline, warp and puppet panels.
- CP5 (M) `free` after CP1: Canvas, Image, Resize, Export, Animate (motion, keyframes, scenes, tracks), sound, video clip and record panels; the layers list's rows; the phone's sheet (`_phone.js`).
- CP6 (S) after CP2 to CP5: close-out. Unused rules leave the stylesheet (`.pgie-seg` and the pills, each after a search); `ui/image-editor-panel-parts.md` complete, panels' memory files corrected where they tell a look; this plan's files and the drawing folder deleted (the folder stays while the drop plan is open). Leftovers: `plans/canvas-panel-redraw-close-out.md`. No `[NEW]` line.

Related: docs/memory/plans/canvas-panel-redraw-screens.md, docs/memory/ui/image-editor-panel-drawing.md, docs/memory/ui/image-editor-parts.md
