---
name: dashboard-printed-page
description: The Welcome dashboard on paper (Ctrl+P): the print block of pg_dash.src.css, what is left out, how the boxes fill the sheets, gradient text and bars without background graphics
module: dashboard
---

## What does the dashboard print?
- The greeting, System Status and the boxes with their figures: the "On paper" block at the end of `assets/css/pg_dash.src.css`. The switch row, shortcuts, "..." menus, links at a box's foot, filter chips, the note field and "Add card" go.
- A period button ("Last 30 days") stays as plain words: a figure without its period says nothing.
- A new control in a box that is not a `.btn`, `.pg-button` or `.pg-icon-button` (those are hidden by `backend.src.css`) needs its class in the block's hidden list.

## Why was it nine half-empty sheets?
- A box stretched to its row keeps that height when it is carried to the next sheet. On paper the grid has `align-items: start` and a box `break-inside: avoid`; the setup list prints in two columns and a map is at most 11rem tall, so a second box fits beside or under it.
- The default boxes: 7 sheets before, 5 after, on A4 and on Letter; all boxes 11 and 12 before, 9 or 10 after, by how much the boxes have to say (#18154).

## Why not CSS columns?
- They pack tighter, but Chromium tears a box in two when it evens the columns out, in spite of `break-inside: avoid`; as an inline box it is not torn but cut off at the sheet's end.

## Why did the name and the score vanish on paper?
- They are painted by a gradient clipped to the letters, and the print dialog leaves backgrounds out by default. Every `background-clip: text` rule of the file needs its selector in the block's ink rule; `tests/dashboard_print_page_test.php` compares the two lists.
- Bars, legend swatches and map shades are figures: `print-color-adjust: exact` on the box's body.

Related: docs/memory/ui/panel-printed-pages.md, docs/memory/ui/dashboard-v2-overview.md
