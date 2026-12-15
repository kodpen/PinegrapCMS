---
name: custom-style-split-hunt
description: Bug hunt of the custom style's Split (2026-12-15): the Hover, Focus and Pressed rules now go with the copy; what read clean nearby and what was left
---

## What was fixed?
- Split ("N elements use this style") gave the element a new `pgs-` class with the base rule and the screen sizes' `@media` rules only.
- The rules the Options panel's states write on the class (`.pgs-x:hover`, `:focus-visible`, `:active`, their line fallbacks `…:where(:not(…))`) and a pseudo-element's rule stayed on the old class: the split element lost every state's look. `split()` in `assets/js/pg_custom_style.js` now copies each rule of the element's own (`ownSelector()`), in order; see [[custom-style]].

## What read clean?
- `pg_design_issues.js` and `style_designer_issues.js` (Check for issues, DSO4): grouping, counts, the run counter against late answers, Check again.
- `_sdDialogTargets()`, `_sdOpensState()`, `_sdSetOpens()` (Opens on click).
- `pg_canvas_guides.js` distances, inner, nearestStep, columns, layout; `pg_compare_look.js` liveTree, withBase, side values.

## What was left?
- `contentLayout()` in `pg_canvas_guides.js` reads `justify-content: left` / `right` as start / end, so on a right-to-left page a grid set to `left` or `right` draws its layout lines on the other side. Rare (a design without Bootstrap, RTL, a physical keyword); not changed.
- `_sdDialogTargets()` lists an offcanvas only by the `offcanvas` class; a responsive one carrying `offcanvas-lg` alone is not offered.

Related: docs/memory/designer/custom-style.md, docs/memory/designer/designer-options-states.md
