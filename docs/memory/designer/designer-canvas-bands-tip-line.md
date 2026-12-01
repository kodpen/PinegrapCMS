---
name: designer-canvas-bands-tip-line
description: The spacing bands' first-use line ("Drag the edge of a tinted band…") goes and comes back with the bands: not on the Prototype tab, not with no selection (#12595)
---

## When does the bands' first-use line show?
- Only while the bands are drawn. The part `bands` (`style_designer_bands.js`) puts it under the canvas bar (`#sd-bp-bar`) in `_bdTip()` on its first `draw()`, once per person until "Got it" (tip `canvas-guides`, the tour's tip state).
- `hide()` takes the line out of the page with the bands layer: the Prototype view open (`_sdBandsNode()` is null while `_sdProto.open`), the selection emptied, a locked element. The next `draw()` puts the same line back after the bar; "Got it" drops it for good (`S.tip = null`, `tipDue()` false after that).

## What was the fault?
- Issue #12595: switching from Design to Prototype kept "Drag the edge of a tinted band to change the spacing…" under the canvas bar, though no band is drawn there. `hide()` hid only `.sd-cgb-layer`; the line stayed until "Got it".
- `.sd-cgb-first` sets `display: flex`, so a `hidden` attribute would not hide it: the line is removed and re-inserted instead.

## What checks it?
- Seen in Chromium on a sandbox at 1440 and 390 px: an element selected shows the line, Prototype shows none, back to Design shows it again; on the code before the fix the line stayed on Prototype. No unit test reaches the DOM part.

Related: docs/memory/designer/designer-canvas-guides-bands.md, docs/memory/designer/designer-canvas-bands-drag-start.md, docs/memory/designer/designer-tips-off.md
