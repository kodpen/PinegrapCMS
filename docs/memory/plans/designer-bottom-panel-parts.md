---
name: designer-bottom-panel-parts
description: Plan designer-bottom-panel, steps BP1 and BP4 in words: the bottom panel's widths, floors, forms by its own width, tab head, tools row; the shut strip, the status bar's count, the docked form
---

## What does BP1 build? (boards P2 and P4)
- Three parts from 860 px of the panel's own width: HTML, Attributes, the third part. Columns `1fr 5px 240px 5px 1.25fr`; floors HTML 200, Attributes 200, the third part 300 px.
- The two splitters stay and a drag never takes a part under its floor. Stored widths (`--sd-bp-col-w-1`, `-2`) that no longer fit are laid out to fit and written back fitted; the drag keeps the sum.
- From 520 to 859 px two parts: HTML at the left; at the right one part whose head carries the tabs "Styles", "Attributes" (and "Console" from BP2).
- Under 520 px one part, the tabs "HTML", "Attributes", "Styles" (and "Console"); "Edit" then stands in the HTML tab's tools row.
- The form follows the panel's own width (a ResizeObserver on the panel, as `_sdCanvasBarFold()` reads the canvas bar): opening or folding a side column changes it at once.
- When the panel widens and an open tab becomes a part of its own again, the last part shows "Styles". The open tab is remembered per browser; selecting an element never changes it.
- The third part's head, 30 px: its tabs as a small segmented pair at the left, the chevron that shuts the panel (`#sd-bp-collapse`) at the right, nothing else. Until BP2 its only tab at three parts is "Styles": it is then drawn as the head's name, as today.
- A tools row of 32 px under the head belongs to the open tab. Styles: the selected element's tag, the field "Search rules..." taking the free width, "Create", "Export to a File" as its icon with the words in its tip.
- Leaves: the narrow head under 460 px (`_sdBpStylesNarrow()`, class `sd-bp-styles-narrow`), the search button and the field laid over the head (`#sd-styles-find-btn`, `sd-find-open`), and their tests in `tests/designer_right_column_test.php`, rewritten for the new forms.
- The rest of #13607: the size badge of a selected element (`_positionSizeBadge()`) clamps its top too and never draws over the panel.
- Stays: the HTML tree and "Edit", the Attributes form, the rules and their editing, "No element selected", the top edge's drag and the remembered height, the shut state, every id a script, a test or the first tour reads.

## What does BP4 build? (board P5 and the status bars of P2, P3)
- The shut strip, 28 px, reads "HTML", "Attributes", "Styles", "Console"; with errors their count stands in red beside "Console". A press anywhere opens the panel as today; a press on "Console" or its count opens it on the Console tab.
- The status bar shows "2 errors" in red with `bi-x-circle` before Help while the canvas page has errors ("1 error" for one); a press opens the panel on the Console tab. With none it shows nothing.
- The count is of errors, not warnings; it goes with Clear or with a page that loads clean.
- Under 992 px of window the docked form of today stays (three 28 px strips, the touched one opens its sheet): the Console is a tab of the Styles sheet, with the same tools row, list and line.

## What is checked on the screen?
- At 1440, 1280 and 1024 px of window, the left and right columns open and shut: no head cut, the chevron inside the panel, both splitters at their ends, the three forms reached by width alone.
- A browser that holds widths dragged before this plan opens with every part inside the panel.
- The panel at its smallest height and dragged tall; shut and opened again; an element selected, none, several.

Related: docs/memory/designer/designer-bottom-panel-drawing.md, docs/memory/designer/designer-bottom-panel-heads.md, docs/memory/designer/designer-narrow-screen-bars.md
