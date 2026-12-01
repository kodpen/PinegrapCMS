---
name: prototype-modern-drawing
description: The drawing of the Prototype view made clear (owner 2026-11-29): where the two sheets are, the sheet "screen" (boards S1 to S9, steps PM1 to PM5) and where the built screen left it
---

## Where is the drawing?
- `designer/prototype-modern-drawing/`: `screen.html` on the folder's `drawing.css`, with `screen-dark.jpg` and `screen-light.jpg`: boards S1 to S9 below, built by PM1 to PM5 (#12402 to #12511; the plan closed in PM6).
- In the same folder `features.html` (with `features.css`), `features-dark.jpg` and `features-light.jpg`: the features (plan closed in PF8), boards F1 to F9 in `prototype-modern-drawing-features.md`.
- The site drawn: the sandbox's design of 37 pages and 83 links. The chrome is always dark (`designer-chrome-tokens.md`); only the sheet follows the theme.
- The screen as built: `prototype-screen.md`, `designer-canvas-bar-prototype.md`, `prototype-far-and-states.md`. What neither the sheet nor memory says is asked of the architect (`workflow/architect-draws-new-part.md`).

## Which board belongs to which step?
- S1 Prototype mode at 1440 × 900, today beside now: the left column, the Options column, the context band and the bottom strip gone, the map from the left edge to one side panel of 320 px. PM1.
- S2 the canvas bar: its zones, the Problems button's three states ("No problems", amber and red "Problems · N"), "View" and "More" open, the side panel shown ("Hide the panel") and hidden (the 32 px rail, "Show the panel"). PM2.
- S3 the whole site at Fit: 47 boxes in place of 91, the bands, the folded band "E-mail pages · 7" with "Show", the "Shared parts" column saying "on N pages", the outside chips, names at 12 px, the legend card. PM4 (the boxes) and PM5 (far away, the e-mail band, the legend).
- S4 a page selected at about 60%: the frame's head, the link marks and arrows, and the Links tab with "Outgoing", the group "From this page's widgets" with "Change in the widget's settings", "Incoming" and "Shared parts on this page". PM4.
- S5 Problems: the list open under the button (here only "Links without a target · 4" with "Suggest targets" and a row's "Set a target"), the empty state, and what is no longer counted. PM3.
- S6 Share from the bar: the "Share prototype" dialog dark as the chrome, filled (links as rows) and empty (the form open), every label today's. PM2.
- S7 the states: "Reading the links…", "The links could not be read." with "Read again", a design with one page ("Add the next page"), and viewing only with its strip and the disabled controls. PM5.
- S8 narrow: 1024 px (the count folded, then the words of Sketch, New page, View and More; the panel 280 px), the panel hidden, and under 768 px the panel as a drawer opened by "Links". PM2.
- S9 where each control stands, today against now. PM2, PM3; written into `designer-canvas-bar-prototype.md`.

## What does a step do with its board?
- It builds the board with the parts of the Design examples screen (`design_examples.php`) and the look's tokens; the sheet's own CSS is a drawing, never copied into the product.
- It opens its screen on a sandbox at 1,440 and 390 px, light and dark, beside the board, and says in its PR where it left the sheet and why. Those places: below (PM6), `prototype-modern-drawing-features.md` (PF8).

## Where did the built screen leave the sheet "screen"?
- S1, S2: the panel opens by default from 768 px. The bar's Links and Comments buttons are gone: the panel's tabs carry them, the Comments badge on its tab and rail; under 768 px a "Links" button opens the drawer.
- S3: View's switch reads "Map legend", as "Legend" already translates as a form's "Başlık". The shortest path's bar moved to the foot's middle, clear of the legend. At 390 px Fit is 10%: only the start, the selected and the hovered frame carry a name; headings are cut with an ellipsis.
- S4 to S9: as drawn (#12425, #12449, #12466, #12511).

Related: docs/memory/designer/prototype-overview.md, docs/memory/designer/prototype-modern-drawing-features.md, docs/memory/workflow/designer-sheet-rules.md
