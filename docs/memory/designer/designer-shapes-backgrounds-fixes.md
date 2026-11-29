---
name: designer-shapes-backgrounds-fixes
description: Mask, Clip shape, background layers and easing curve since the #12494 hunt: mask shorthand, emptied number fields, stop Position slider, eight layers and a colour, Esc
---

## What happens to a hand-written `mask` or `-webkit-mask` shorthand when a mask is chosen?
- It goes: `PGClipShape.writeMask()` takes both shorthands out of the rule (Normal's or the state's) before it writes the eight mask properties, also for None.
- Symptom fixed (#12494): the shorthand stayed beside the new properties, the Mask list still read "Custom", and None could not take the mask away.

## What does an emptied number field write?
- Nothing. In Clip shape and Mask (`changed()` in `style_designer_shape.js`) and in a background layer (Angle, Start, Opacity, a stop's Position), a field left empty or with no number draws its row again with the value it had.
- A circle's Size is a number; only the mask's Size (Contain, Cover, Original) is a word.
- Symptoms fixed (#12494): an emptied circle Size wrote 50 %, an emptied Point, Amount or Length the row's least, an emptied gradient Angle 0deg, an emptied Opacity 100 %.

## Which stop does a gradient stop's Position slider move?
- The chosen one, all through the drag. Each step of the slider starts again from the written stops, so the chosen index is kept as it was before the step (`input` handler in `style_designer_bglayers.js`); the stops are put in order when the value is written.
- Symptom fixed (#12494): a stop dragged past another sorted the stops and changed the chosen index, so the next steps and the write moved the other stop.

## What of eight layers and an old custom colour?
- Nine layers, one more than the list takes: `PGBgLayers.read()` gives null, so the background shows "This background is written by hand and is kept as it is." and nothing is written until "Start a list".
- Symptom fixed (#12494): the colour was left out of the list and the next change of a layer removed it.

## What does Esc do right after the easing curve's arrow keys?
- Shuts the editor and the curve stays: keys not yet rested (500 ms) are written once the editor is shut, after `closed()`, so the panel drawing the write brings does not open it again. The same for the "Edit the curve" button.
- Symptom fixed (#12494): the keys' curve was lost with the timer.

## How are the parts tested?
- `tests/designer_bg_layers_test.php`, `designer_clip_shape_test.php` and `designer_curve_test.php` drive the parts `bglayers`, `shape` and `curve` under Node with a stub editor and panel (`designer_bg_layers_part()`), besides the pure models.

Related: docs/memory/designer/designer-focus-shape-layers-fixes.md, docs/memory/designer/designer-options-shape.md, docs/memory/designer/designer-options-bg-layers.md, docs/memory/designer/designer-options-curve.md
