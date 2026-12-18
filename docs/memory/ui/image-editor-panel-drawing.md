---
name: image-editor-panel-drawing
description: The drawing of the Artifact Canvas's side panel and drop sign (ui/image-editor-panel-drawing/): its eight boards, which step builds which line, what was not drawn
module: image_editor
---

## Where is it?
- `docs/memory/ui/image-editor-panel-drawing/`: the sheet `panel.html` (eight boards, their numbered change lists, the table of the parts), `panel-dark.jpg` and `panel-light.jpg`. Labels and lists are Turkish.
- Each board is a page of its own (`today-crop.html`, `new-crop.html`, `today-adjust.html`, `new-adjust.html`, `today-text.html`, `new-text.html`, `parts.html`, `drop.html`), drawn with the editor's stylesheet by relative path and `board.css`; `?theme=dark` or `?theme=light` picks the theme.
- Owner (2026-12-18, agent channel message 3417): "Evet, böyle yapılsın" (`workflow/decisions-made-panel-23.md`). The plans: `plans/canvas-panel-redraw.md` (the panel) and the drop plan, `canvas-drop-layers` (the sign), closed in CD3 (`image-editor-drop.md`).

## Which board shows what?
- 1: today's Crop panel, the screen the owner sent (pins A to H). 2: the new Crop (lines 1 to 9).
- 3: today's Adjust (I, J). 4: the new Adjust (10 to 12).
- 5: today's panel of a text layer (K to O). 6: the new one (13 to 19).
- 7: the new parts twice enlarged, each with its states (20 to 25): mode bar, tile, slider, number field, ruler, icon row and foot bar.
- 8: the whole window while a file is dragged over it, with today's panel: only the drop sign is new (26 to 28).
- The table: each part's markup and rule, what does not change, what was not drawn, the steps.

## Which step builds which line?
- Each numbered line ends in its step. CP1: 1 to 9, 20 to 25. CP2: 10 to 12. CP3: 13 to 19. CD1 (the drop plan): 26 to 28.
- Lettered pins are today's faults, for the difference; nothing is built from them.

## How does a step use it?
- It opens the picture first (`Read` shows a JPEG; the sheet is 1850 px wide and long, so it reads the board's own page for a measure) and builds its lines as drawn, in the drawing's words. Its "Screen check" ticks each number: built, or why not.
- `board.css`: the rules under "The panel's new rules: these are the product's" move into `pg_image_editor.src.css` as they are, with the tokens `--pgie-field`, `--pgie-field-h` and `--pgie-knob` in both themes. What stands above that line is only for the drawing.
- The boards hold the editor's real markup of that day with the new parts in place: a class the drawing names is the class to build.

## What was not drawn?
- Select's panel (CP2); the Draw, Sticker, Frame, Elements, Redact, Area and Vector panels (CP4); the Canvas, Resize, Export, Animate, sound and video panels, the layers list and the phone's sheet (CP5). They are turned with the same parts by the rules of `plans/canvas-panel-redraw-screens.md`.
- The Assistant tab's inside does not change.
- Board 8 shows today's panel on purpose: the sign does not wait for the panel.

## Where is it once the plans have closed?
- The panel plan's close-out step deletes the folder and names here the commit that still holds it (`workflow/drawing-leaves-repo.md`); the drop plan, closed first, does not hold it.

Related: docs/memory/plans/canvas-panel-redraw.md, docs/memory/plans/canvas-panel-redraw-screens.md, docs/memory/ui/image-editor-overview.md, docs/memory/workflow/drawing-is-real.md
