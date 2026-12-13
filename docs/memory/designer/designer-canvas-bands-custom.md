---
name: designer-canvas-bands-custom
description: The canvas spacing bands in a design without Bootstrap (CD2 #15237): a step written as a CSS length through PGSpacingCss for the canvas size, the pixel label, no column handle, Escape on a key change
---

## Do the bands show in a design without Bootstrap?
- Yes, since CD2 (#15237): `_sdBandsNode()` has no `_sdUsesBootstrap()` condition. The same bands, handles, equal gaps, Shift, Alt, Escape and first-use line as a Bootstrap design (`designer-canvas-guides-bands.md`).
- Owner (2026-12-12): the canvas guides and the handles work in a custom design too (`workflow/decisions-made-product-216.md`); the rules all guides keep: `designer-canvas-guides-overview.md`.

## What does a drag or an arrow write there?
- The host's `css` (`_sdSpCssHost()`, from `_sdSpBoxHost()`): the part calls `PGSpacingCss.change()` and `host.css.commit()`, one undo step, as the Spacing box does (`designer-spacing-css.md`).
- The step is Bootstrap's scale as a length (`PGSpacingCss.stepValue()`: 0, 0.25rem, 0.5rem, 1rem, 1.5rem, 3rem, auto), on the `pgs-` rule for the size the canvas width stands for (`PGCanvasBands.sizeFor()`), not the box's chooser.
- That width is the canvas window's `innerWidth`, the one `@media (min-width: …)` matches; the `<html>` box's `clientWidth` left a classic scrollbar out (753 at a 768 px canvas), so a band at MD wrote SM, which the MD rule beat (fixed in the bug hunt of the area). A custom style off: the style attribute, every size.
- A start of auto is read from the CSS (`PGSpacingCss.readEl()`, the attribute over the rules).

## What does the label show?
- The pixels without a step number: "24 px", "48 px · top and bottom"; auto still reads "auto 186 px".

## Why no column handle?
- It writes a Bootstrap column's span (`col-*`); `_sdBandsCol()` returns null without Bootstrap. A child's width there is the Width row.

## Why does Escape end a key change in every design?
- `_bdBegin()` and `_bdColBegin()` put `_bdEsc` on the window's capture for a key change as for a drag. Before #15237 only a drag did: with the tour's invite card shown, its document listener took Escape first and the preview stayed inline (`margin-top: 48px !important`) on the canvas.

## Where is it tested?
- `tests/designer_spacing_css_test.php`: `change_over_elements`, `read_element`, `step_value`; `tests/designer_canvas_bands_test.php`: `in_a_design_without_bootstrap`. Drag, Alt, arrows, Escape, undo and the published page checked in Chromium on a sandbox at 1440 and 390 px.
- Left (#15237): a moved classic style (`legacy`) was not opened, though it takes the same path; dev.pinegrap.com was not checked.
