---
name: image-editor-panel-adjust-select
description: Artifact Canvas Adjust panel and Select's selection panel built of the panel's parts (CP2): slider rows, Details fold, icon rows, Reset's place, a type's own controls
module: image_editor
---

## What did Adjust and Select become? (CP2, #16261)
- Adjust: tabs on the tab line, slider rows in a `.pgie-flush` part, Details a folded part (`.pgie-fold`), filter tiles on the tiles' ground. Reset is the controls' part-head action (`Editor.headers.adjust` gone).
- Select: Arrange, Groups, Align with distribute, duplicate and delete as icon rows (a disabled button dimmed), opacity a slider row. A type's own controls not yet of parts keep a padded part (`.pgie-ownpanel`); parts (an Adjust inside layer) join the panel's.
- A slider name over 78 px wraps onto a second line (`image-editor-panel-use.md`).

## Why does Select wrap a type's own controls?
- Shape, text, sticker and the other types' controls (`layerTypes[type].panel`) are turned by CP3 to CP5. Until then they need the old padded column; `ownPanelInto()` in `_layers.js` keeps them in `.pgie-ownpanel` and lets controls that are all parts (`.pgie-part`, `.pgie-tabline`) join the body, so a type turned later needs no change here.

Related: docs/memory/ui/image-editor-panel-parts.md, docs/memory/ui/image-editor-panel-use.md, docs/memory/ui/image-editor-adjust.md, docs/memory/ui/image-editor-layers.md
