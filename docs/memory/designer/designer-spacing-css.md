---
name: designer-spacing-css
description: The Spacing box in a design without Bootstrap: margin and padding as CSS on the pgs- class per size (pg_spacing_css.js), shorthands, the moved inline value, the style attribute fallback
---

## Why CSS, and why the pgs- rule?
- Owner (2026-12-12): a design without Bootstrap gets the Spacing box and the canvas handles; what is a class in a Bootstrap design is CSS there (`workflow/decisions-made-product-216.md`).
- Architect (2026-12-12): the CSS goes on the element's own style rule, kept a screen size as Width and Height are, not the style attribute. No table, column or endpoint; no `!important` written; only the `pgs-` class enters the page's tree. Left out: negative margins by drag and a design variable in the box (typed values only).

## When does the box write CSS?
- In a design without Bootstrap (`!_sdUsesBootstrap()`: Custom and a moved classic style). `_sdSpBoxHost()` then carries `css` (`_sdSpCssHost(nodes)`) and the part draws `_spcDraw()`; a Bootstrap design's host has `css: null` and writes today's classes, byte for byte (`designer-spacing-box.md`).
- `_sdHideBootstrapControls()` keeps `[data-sd-spbox]` (and its section) and still removes the ten class rows and the corners' box.

## Where does the CSS go?
- `assets/js/pg_spacing_css.js` (window.PGSpacingCss, pure, in the part `spacing` after PGSizeStyle): `margin-top` … `padding-left` as declarations of the element's `.pgs-xxxxxx` rule, the base rule for XS and one `@media (min-width: …)` rule a larger size, written through `PGSizeStyle.write()` (`designer-size-per-screen.md`). The class is made at the first value.
- Sides are physical: the box's `e` is right, `s` left.
- Read: side declarations and `margin` / `padding` shorthands of one to four values, the later declaration winning in a rule, a larger size over a smaller. A shorthand's `!important` stays on each side, never read as a value.
- A side of a shorthand writes the four sides in its place (only that side changes); Alt writes the shorthand (`margin: 1rem`) in place of every side.
- A side the style attribute holds (an inline value beats every rule) moves into the base rule, after its own declarations, in the same undo step (`moveInline()`).
- Where a custom style is off (`_sdCustomStyleOff()`: a system widget, a shared component, a placement): the style attribute holds one value for every size; no size chooser.
- One change over the selection is `PGSpacingCss.change()`, a side of one element `readEl()`: the box and the canvas bands (`designer-canvas-bands-custom.md`) share them.

## Which values?
- Any CSS length, `auto` on margins ("oto" read too), `var(--…)`, `calc()`, `min()`, `max()`, `clamp()`; a bare number is px (`0` stays `0`). Refused: `;`, `{`, `}`, a word, several values, auto or a negative value on padding.
- Drag and arrows step 0, 0.25rem, 0.5rem, 1rem, 1.5rem, 3rem (auto above on margins), from the nearest step of a typed length; the drag shows px.
- A drag back to its start keeps the value as typed; a length past the scale stays with no step that way (`designer-custom-spacing-hunt.md`).

## What does a side show?
- Its length as written ("24px"), accent when set at the chosen size, grey when inherited. With one element, the canvas at the chosen size and a px or rem value, a side whose drawn length differs (a rule of the design's stylesheet wins) is grey with "Set by the design's stylesheet".

## Where is it tested?
- `tests/designer_spacing_css_test.php`: sides at every size, the cascade, shorthands, values and refusals, the moved inline value, the style attribute, steps, a change over elements, the wiring. Not unit-tested: the drawing, drag and the stylesheet check in a browser.
- Left, not seen in a browser (#15207): the grey "Set by the design's stylesheet" state, the style attribute fallback inside a system widget or shared component, and a moved classic style (`legacy`). Seen in every design, older than CD1: Shift+Enter in a side's field writes that side only; Enter on an invalid value closes the field without the red frame.
