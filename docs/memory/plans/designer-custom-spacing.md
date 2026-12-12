---
name: designer-custom-spacing
description: Plan (owner 2026-12-12): in a design without Bootstrap the Spacing box, the canvas bands and handles and the layout lines work, with margin and padding kept as CSS; steps CD1-CD4
priority: 6
---

## What is asked?
- Owner (2026-12-12, `workflow/decisions-made-product-216.md`): the canvas guides and the margin and padding handles work in a custom design too; what is a class in a Bootstrap design is CSS there.
- "Without Bootstrap" is `!_sdUsesBootstrap()`: the Custom framework and a moved classic style (`designer/design-framework.md`). Never ask the key's text.

## What does it never do?
- Change what a Bootstrap design writes or reads: its classes stay, byte for byte (`designer/designer-spacing-box.md`, `designer-canvas-guides-bands.md`); the tests of both stay green unchanged.
- Add a table, a column or an endpoint, write `!important`, or put anything into the page's tree but the `pgs-` class the element's own rule needs.
- Bring back the Bootstrap-only controls `_sdHideBootstrapControls()` removes; only the Spacing box returns.

## Which steps? (claim as `[plan:designer-custom-spacing] <step>`)
CD1 then CD2: they share the Spacing box's host in `assets/js/style_designer.src.js`. CD3 holds other files and goes beside them. What each builds: `designer-custom-spacing-steps.md`.

- CD1 (M) The Spacing box in a design without Bootstrap, and the writer that keeps margin and padding as CSS. Screen step.
- CD2 (M) The bands and handles on the canvas. Screen step, after CD1.
- CD3 (S) Layout lines and Measure in a design without Bootstrap. Screen step.
- CD4 (S) Close-out, after the three.

## What does every step keep?
- The canvas guides' rules (`designer/designer-canvas-guides-overview.md`): one undo step a drag or key change, no handle on a node the operator may not edit, nothing in the Preview, no listener while nothing is selected, "Canvas guides" off turns all of it off.
- A source sits in one bundle only; `node --check` on each source; texts through `_sdT()` and `tools/tr_add.php`.
- A Custom design and a Bootstrap design both opened on a sandbox at 1440 and 390 px, light and dark; the published page compared with the canvas; "Screen check" filled.

## What is left out?
- The column handle: it writes a Bootstrap column's span. In a design without Bootstrap a child's width is the Width row, a value a screen size already.
- Negative margins by drag, and a design variable offered in the box (`designer/design-variables-spacing.md` is Bootstrap's): typed values only.

Related: docs/memory/workflow/decisions-made-product-216.md, docs/memory/plans/designer-custom-spacing-steps.md, docs/memory/designer/designer-canvas-guides-overview.md
