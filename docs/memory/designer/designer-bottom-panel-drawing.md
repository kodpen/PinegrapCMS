---
name: designer-bottom-panel-drawing
description: Drawing of the Page Design Studio's bottom panel drawn anew (2026-12-05): parts by the panel's own width, heads never cut, the Console tab and its line; which board is which step
---

## Where is it?
- `docs/memory/designer/designer-bottom-panel-drawing/` (removed once built; in git at `592ad1f18a`): `panel.html`, `panel.css`, `panel-dark.jpg`, `panel-light.jpg`. It is built from the frame drawing's parts (`../designer-frame-tidy-drawing/drawing.css`); the editor's chrome is dark in both pictures.
- Drawn by the architect for plan `designer-bottom-panel`. The owner chose the form on 2026-12-05 (`workflow/decisions-made-product-166.md`): the panel stays at the bottom; a first sheet with the panel at the left and right was not chosen and is not kept.

## Which board belongs to which step?
- P1 is today, for the difference. BP1: P2 (widths, heads, tools row) and P4 (the parts by width). BP2: P3 and P6 without the line. BP3: the line of P3 and P6 (typed, the first paste, a content-level user). BP4: P5 (shut) and the status bar's count. P7 lists every part, today and drawn.

## What does the sheet fix for the parts?
- Three parts side by side from 860 px of the panel's own width: HTML, Attributes (240 px), the third part; floors of 200, 200 and 300 px, the two splitters stay.
- From 520 to 859 px two parts: HTML, and one part with the tabs Styles, Attributes, Console. Under 520 px one part with the tabs HTML, Attributes, Styles, Console; "Edit" then stands in the HTML tab's tools row.
- By the panel's own width, as the canvas bar folds: opening a side column changes the form at once. Under 992 px of window the docked form of today stays.

## What does it fix for the heads?
- The third part's head holds only its tabs and the chevron that shuts the panel, so it is whole at every width.
- A tools row of 32 px under the head belongs to the open tab. Styles: the selected tag, the field "Search rules..." taking the free width, "Create", "Export to a File" as its icon. Console: the filter and Clear.
- The narrow Styles head under 460 px and the search laid over the head leave.

## What does it fix for the Console?
- A tab beside Styles with the count of errors in red. Its list: a level's icon, the message in the code face, the file and line at the right, a count for a repeated message; newest at the bottom.
- The filter "All", "Errors", "Warnings" with counts, and Clear. Empty: "No messages. What this page writes to the console, and its errors, appear here."
- The line at the part's bottom edge, placeholder "Run JavaScript on this page": Enter runs it on the canvas page and writes it and its result as two rows.
- The first paste asks once a browser: "Pasted code runs on this page as you. Paste only code you understand." with "Paste" and "Cancel".
- A row "Page loaded again" marks where the canvas document was replaced. A content-level user sees the list without the line.
- The count of errors also stands on the shut strip beside "Console" and in the status bar as "2 errors" beside Help; a press opens the panel on the Console tab.

## What stays?
- The HTML tree and "Edit", the Attributes form, the rules and their editing, the top edge's drag and the remembered height, the shut state per browser, every id a script or a test reads.

Related: docs/memory/designer/designer-bottom-panel-heads.md, docs/memory/designer/designer-canvas-console-capture.md, docs/memory/designer/designer-frame-tidy-drawing.md, docs/memory/designer/designer-narrow-screen-bars.md
