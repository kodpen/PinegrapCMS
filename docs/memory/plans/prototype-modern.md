---
name: prototype-modern
description: Plan (owner 2026-11-29, channel message 15720): the Prototype view made clear: the screen to the map, a bar that says its words, Share in it, problems a designer can fix; steps PM1 to PM6
priority: 6
---

## What is asked?
- Owner (2026-11-29): the view is useful but confusing; it is made modern and easy to use, and a button like Share stands in it. Decided: `workflow/decisions-made-product-124.md`.
- Drawn: `designer/prototype-modern-drawing.md`, sheet `screen`. The screens in words: `prototype-modern-screen.md`. Each step's detail: `prototype-modern-steps.md` (PM1, PM2), `prototype-modern-steps-2.md` (PM3, PM4), `prototype-modern-steps-3.md` (PM5, PM6). The features that follow: `prototype-features.md`.

## What is there today? (sandbox, a design of 37 pages, 2026-11-29)
- The view (`section#sd-proto`) lies over the canvas only. The editor's left column, the empty Options column, the idle context band and the bottom panel's strip stay: the map gets 1,034 of 1,920 px, about 555 of 1,440.
- The bar folds to icons without words even at 1,920 px, hides the count, and takes two rows at 1,440.
- 91 boxes for 37 pages: 45 of the 54 shared parts are system widgets, 44 of them placed on one page. Fit is 18% (10% at 1,440), a page's name 3.5 px.
- 25 of 29 warnings are not the designer's to fix: the one broken link is an address the server fills; 9 unreached pages are 7 e-mail pages, the Page not found page and a checkout page; 15 of 19 links without a target are a widget's own buttons.
- Cart to checkout is not drawn: the widgets' next-page settings are not read.
- "Share prototype…" stands only in the top bar's Preview menu, and its dialog is white inside the dark studio.

## What must it never do?
- Break K1 to K9 of `designer/prototype-view-rules.md`: an arrow is the link's href, who may draw, the two warnings, the keys, one definition of broken, the kept places, the snapshot, the pure module tested in Node.
- Move a frame the operator placed, or change a saved `proto` place, a share link or a comment.
- Change the editor's docking: what stood open or docked before the view opened stands so after it closes.
- Hide a real fault: a link no page answers stays broken, a page no link or widget setting leads to stays listed.
- Add a schema change or a new endpoint: none is needed.

## Which steps? (tests red first; each waits for the one before it)
- PM1 (M) the screen: in Prototype mode the map runs from the window's left edge to the side panel; board S1.
- PM2 (M) the bar: zones with words, "Problems", "View", "More", "Play" and "Share"; the Share prototype dialog in the studio's theme; boards S2, S6, S8, S9.
- PM3 (M) the problems: what counts, the widgets' next pages read, one list; board S5.
- PM4 (M) the boxes: a system widget placed on one page is part of that page; boards S3, S4.
- PM5 (M) far away and states: names readable at Fit, the e-mail band, the legend, the four states; boards S3, S7.
- PM6 (S) close-out: the memory files this plan changes corrected, `designer/prototype-overview.md` written, this file and its four files deleted.
- Every step changes `assets/js/style_designer.src.js` or `assets/js/pg_proto_hotspots.js`: one worker at a time, the next after the landing.
- A screen step opens the view on a sandbox at 1,440 and 390 px, light and dark, with a design of thirty pages or more, and fixes in its PR what it meets there.

## What is not covered?
- The features of `prototype-features.md`; the Sketch tool's own controls; the viewer `prototype.php`; the editor's bar in Design mode.

Related: docs/memory/plans/prototype-modern-screen.md, docs/memory/plans/prototype-modern-steps.md, docs/memory/plans/prototype-features.md, docs/memory/designer/prototype-view-rules.md
