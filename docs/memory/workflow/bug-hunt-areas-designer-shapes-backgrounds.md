---
name: bug-hunt-areas-designer-shapes-backgrounds
description: Bug hunt of Clip shape, Mask, the easing curve and background layers (2026-11-29, #12494): the five faults fixed, what read clean, what was not tried
---

## What was read?
- `assets/js/style_designer_shape.js`, `style_designer_curve.js`, `style_designer_bglayers.js`, `pg_clip_shape.js`, `pg_bg_layers.js`, `pg_size_style.js` and their tests. Area named in `bug-hunt-areas-12.md` (`designer-shapes-backgrounds`); what #12468 fixed in the last two was not read again.

## What was fixed?
- A chosen mask left a hand-written `mask` shorthand in place: the list kept "Custom" and None did not take it away.
- An emptied number field wrote a value: a circle's Size 50 %, a gradient's Angle 0deg, an Opacity 100 %, other rows their least.
- A gradient stop's Position slider dragged past another stop moved the other stop.
- Esc within 500 ms of the easing curve's arrow keys lost their curve.
- Eight background layers and an old custom colour: the next write removed the colour.
- Rules and symptoms: `designer/designer-shapes-backgrounds-fixes.md`.

## What read clean?
- The shape and mask model's read-back (polygons drawn again), the state rules (As Normal, None, a state equal to Normal not written), the dashed outline's test; background layers read and written, palette stops, hints, the layer order by drag and keys, the stale focus; per-size rules and Hide on / Sticky from of `pg_size_style.js`.

## What was not tried?
- No browser run: the parts were driven under Node with stubs.
