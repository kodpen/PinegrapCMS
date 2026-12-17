---
name: designer-interactions-hunt
description: Bug hunt of the designer's Interactions (2026-12-17): an inline link, icon or span with a moving effect stood still on the page, now drawn inline-block; what read clean
module: designer_fx
---

## What was fixed?
- A text link, an icon (`<i class="bi …">`) or a span with Slide, Scale, Zoom out, Rotate in, Parallax, Zoom on scroll or Rise on scroll did nothing on the published page, in Preview and with Play on the canvas: a browser applies no transform to an inline box. Seen in Chromium: hover Scale on a link and hover Slide up on an icon left their box where it was; the same span as inline-block moved.
- Now `pg_fx.src.js` draws such a node (each staggered child alike) inline-block while it can move: `moves(effect)` names the transform effects, `boxed()` writes `display: inline-block` when the computed display is `inline`, keeping the node's own inline display in `pgFxBase.display`.
- Left alone: Fade in, Blur in and Reveal (opacity, filter and clip-path apply to an inline box), a picture, svg, video or another replaced element, a box that is not inline, and every node under reduced motion.
- Reduced motion turned on while open gives the node its own display back (`unboxed()` in `still()`), as does Play on a paused canvas once it ends; `restore()` leaves the display, so a hover node played once still moves on hover.
- A one-line inline box becomes about 1 px taller as inline-block (its own line box); a link that wraps over several lines wraps as one box once it has a moving effect.

## What read clean?
- Normalizer and twins (`pg_fx_normalize()` / `_sdFxNormalize()`, `pg_fx_attrs()` / `_sdFxAttrs()`): the easing is escaped on the page and holds only curve characters in the editor; numbers are ints.
- The site runtime on a page without a target: a pause button whose `aria-controls` names nothing finds the nearest autoplay video or does nothing; a scene with fewer than two layers is left as it is; no IntersectionObserver plays at once.
- Canvas: entrances drawn again by a later render show in place, chapters and scenes are not bound, a paused canvas answers reduced motion, the Play button binds a node drawn after the last bind.
- The code view hands `data-pg-fx*` back to `props._fx`; panel texts go through `_sdT()`.
- Interactions are effects only: there is no "open modal", "scroll to" or show/hide action with a target id, so no id can dangle after a copy or delete.

## What was left?
- A hover effect goes back on `mouseleave` while focus is still inside the node, and on `focusout` while the pointer is still over it.
- Hover and click listeners are not bound on a node first bound under reduced motion; turning reduced motion off while the page is open does not add them.

## How is it tested?
- `test_designer_fx_script_moves_an_inline_box` in `tests/designer_fx_test.php`; checked in Chromium on a static page with the source script.

Related: docs/memory/designer/designer-interactions-script.md, docs/memory/designer/designer-interactions.md
