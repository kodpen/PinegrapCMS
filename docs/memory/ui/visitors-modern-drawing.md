---
name: visitors-modern-drawing
description: The drawing of the Visitors redraw: three sheets on the look's tokens (the frame and Overview, the Content tab, a record's own view), what each board holds and how the pictures are made
---

## What is drawn?
- `ui/visitors-modern-drawing/`: `layout.html`, `content.html` and `record.html` on `../look-sheet/sheet.css`, with `drawing.css` (the report screen's parts and this drawing's own) and `drawing.js` (the chart and the trend lines); each sheet as `-dark.jpg` and `-light.jpg`.
- Approved by the owner on 2026-12-29 (`workflow/decisions-made-product-464.md`); the plan is `plans/visitors-by-record.md`, the screens in words `plans/visitors-by-record-screens.md`.
- Each sheet: the screen at 1920 px with numbered pins; under it the numbered list of changes (the part, what it is today, what it becomes, the step that builds it) and the part's other states.
- `layout.html` also shows which section sits in which tab, the period menu as it opens, and today's screen from `visitors-screen-look/wide-light.webp`.
- `content.html` also shows the dashboard card and the 390 px width.
- `record.html` also shows the Clicks list today and after, the record choice of the designer's Clicks layer, and what changes in the counter.
- The figures and the records' names on the sheets are examples.
- `menu.html`: the menu's flyout for Visitors, today's beside the two shapes offered. The owner chose A (poll 647): the line "Overview" with the five other tabs on the rail under it. Board B, six equal lines, was not chosen.

## What was refused first?
- Three wireframe canvases. Owner (2026-12-29): a drawing is made with the panel's own parts, not as a supposition ("çizimleri varsayımsa değil panelin koduyla gerçek olarak yapıyoruz"). The sheets followed (`workflow/architect-draws-new-part.md`).
- Then three rows of controls one under another: `controls-one-row.md`.

## How are the pictures made?
- Each sheet is opened in headless Chrome once per theme (`data-theme` dark, then light) at device scale 1, the window as large as its `.stage`, and saved as a JPG.
- Inter is loaded for the render from `pinegrap/assets/fonts/inter/InterVariable.woff2`, under the names "Inter" and "Inter Display", by a style added to the copy that is opened; the sheet itself is not changed.
- A sheet's caption goes to the Workspace from a UTF-8 file: a form field typed on a Windows shell loses its non-ASCII letters.
