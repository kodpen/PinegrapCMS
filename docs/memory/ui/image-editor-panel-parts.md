---
name: image-editor-panel-parts
description: The Artifact Canvas side panel's own parts (tab line, mode bar, part, tile, icon row, slider row, number field, ruler, foot bar): their makers in the core, their rules, how a panel uses them
module: image_editor
---

## Where are the parts?
- The makers are the core's (`assets/js/pg_image_editor.js`), handed to every tool on `PgImageEditor.parts`; the rules are under "Panel parts" in the Panel controls of `pg_image_editor.src.css`, with the tokens `--pgie-field`, `--pgie-field-h` and `--pgie-knob` in both themes.
- The drawing they follow: `ui/image-editor-panel-drawing.md` (board 7); the plan: `plans/canvas-panel-redraw.md`.
