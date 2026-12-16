---
name: bg-layers-corner-gradient
description: Background layers: a linear gradient toward a corner (to top right) is read with its nearest angle but written back as the corner until the angle is typed
---

## How is `linear-gradient(to top right, …)` read?
- `PGBgLayers.parseImage()` gives it the corner's nearest angle (45; 135, 225, 315 for the others) for the Angle row and keeps the corner as `g.to` ('top right', words in either order).
- A side (`to right`) is its angle exactly and keeps no `g.to`.

## How is it written back?
- `PGBgLayers.gradient()` writes `to <corner>` while `g.to` is set and the angle is still the corner's; moving, adding or removing another layer keeps it.
- A value typed or slid in Angle drops `g.to` (`setVal()` in `style_designer_bglayers.js`), so 45 typed is written `45deg`.

## Why?
- A corner is no fixed angle: its line follows the box's shape, about 14 degrees on a 1,200 by 300 banner. Written as 45deg, the first change of any layer turned a banner's gradient.

## Where is it tested?
- `tests/designer_bg_layers_test.php`, `test_designer_bg_layers_corner_kept()`.

Related: docs/memory/designer/designer-options-bg-layers.md
