---
name: image-editor-panel-drawing
description: The drawing of the Artifact Canvas's side panel and drop sign, in git at e07f4c79: its eight boards, which step built which line, what was not drawn
module: image_editor
---

## Where is it?
- In git at `e07f4c79` (`git show e07f4c79:docs/memory/ui/image-editor-panel-drawing/panel.html`), deleted by the panel plan's close-out CP6 (#16291, `workflow/drawing-leaves-repo.md`): the sheet `panel.html` (eight boards, their numbered change lists, the table of the parts), `panel-dark.jpg` and `panel-light.jpg`. Labels and lists are Turkish.
- Each board is a page of its own (`today-crop.html`, `new-crop.html`, `today-adjust.html`, `new-adjust.html`, `today-text.html`, `new-text.html`, `parts.html`, `drop.html`), drawn with the editor's stylesheet by relative path and `board.css`; `?theme=dark` or `?theme=light` picks the theme.
- Owner (2026-12-18, agent channel message 3417): "Evet, böyle yapılsın" (`workflow/decisions-made-panel-23.md`). The plans: `canvas-panel-redraw` (the panel, closed in CP6; `image-editor-panel-parts.md`) and `canvas-drop-layers` (the sign, closed in CD3; `image-editor-drop.md`).

## Which board shows what?
- 1: today's Crop panel, the screen the owner sent (pins A to H). 2: the new Crop (lines 1 to 9).
- 3: today's Adjust (I, J). 4: the new Adjust (10 to 12).
- 5: today's panel of a text layer (K to O). 6: the new one (13 to 19).
- 7: the new parts twice enlarged, each with its states (20 to 25): mode bar, tile, slider, number field, ruler, icon row and foot bar.
- 8: the whole window while a file is dragged over it, with today's panel: only the drop sign is new (26 to 28).
- The table: each part's markup and rule, what does not change, what was not drawn, the steps.

## Which step built which line?
- Each numbered line ends in its step. CP1: 1 to 9, 20 to 25. CP2: 10 to 12. CP3: 13 to 19. CD1 (the drop plan): 26 to 28.
- Lettered pins are today's faults, for the difference; nothing is built from them.

## How was it used?
- Each step opened the board of its lines and built them as drawn; `board.css`'s rules under "The panel's new rules" moved into `pg_image_editor.src.css` as they were, with the tokens `--pgie-field`, `--pgie-field-h`, `--pgie-knob`. A class the drawing named is the product's class.

## What was not drawn?
- Select's panel (CP2); the Draw, Sticker, Frame, Elements, Redact, Area and Vector panels (CP4); the Canvas, Resize, Export, Animate, sound and video panels, the layers list and the phone's sheet (CP5). They were turned with the same parts by the rules now in `image-editor-panel-use.md`.
- The Assistant tab's inside does not change.
- Board 8 shows today's panel on purpose: the sign does not wait for the panel.

## Where is it now that the plans have closed?
- Both plans landed; the folder left the repo in CP6. The built panel is the reference; the drawing is read from git at `e07f4c79` for a measure only.

Related: docs/memory/ui/image-editor-panel-parts.md, docs/memory/ui/image-editor-panel-use.md, docs/memory/ui/image-editor-overview.md, docs/memory/workflow/drawing-is-real.md
