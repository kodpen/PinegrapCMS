---
name: designer-fidelity-pass-order
description: The canvas layout pass (_sdCanvasFidelityPass) reads the loop areas a depth at a time and writes after, so a big page is restyled once a depth and not once a list
---

## In what order does the pass lay out the loop areas?
- All areas of one depth are read, then all are written, the outer depth before the inner. An area inside another reads what the outer one's write gave its layout parent, so one flat read of all of them would leave it with the layout of the pass before.
- `_sdFxGhostImageSizes()` runs after the areas are laid out.

## Why (symptom)?
- Reading an area after writing the one before made the browser restyle the canvas once a list: a page of 3,649 canvas blocks with 32 lists blocked the browser 11.6 s on opening and 5.6 s for one duplicated block.

Related: docs/memory/designer/designer-performance.md, docs/memory/designer/designer-canvas-redraw-paths.md
