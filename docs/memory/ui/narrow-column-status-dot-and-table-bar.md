---
name: narrow-column-status-dot-and-table-bar
description: In a narrow column a System Status detail row keeps its dot beside the label's first line (grid), and a message table's frame always draws a thin sideways bar (panel and guest page)
---

## How does a System Status detail row wrap a long label?
- `pg_system_status_detail_row()` (`includes/fn/health_gauge.php`) prints the status dot (`.pg-health-dot`) as the first child of `.pg-job-panel-text`. `.pg-job-panel-text:has(> .pg-health-dot:first-child)` (backend.src.css) is a grid, `auto minmax(0, 1fr)`: the dot in the first column, the words in the second, wrapping under their own first word.
- The note variant's outer `.pg-job-panel-text` holds no dot of its own and keeps its block flow; its inner label gets the grid.

## Why a grid and not an inline dot?
- A Bootstrap icon's `::before` is `inline-block`, a line break opportunity. At 390 px a label whose first word was wider than the room beside the dot (a file name, an `a_b_c` key) broke after the dot and left it alone on the first line; `overflow-wrap: anywhere` only breaks inside a word when the line has no other opportunity.

## How does a message table show that it scrolls?
- `.ws-table-wrap` (message, thread and forward tables, `includes/workspace/render.php`) styles its `::-webkit-scrollbar`: 6 px, thumb `--pg-scrollbar-thumb`, radius 3 px. A styled WebKit bar is classic, so Chromium and Safari draw it always, also where the system uses overlay bars (macOS, phones). Firefox takes `scrollbar-width: thin` and `scrollbar-color` only under `@supports not selector(::-webkit-scrollbar)`, as the pair would switch Chromium off its own rules.
- A table that fits has no bar. The table's width rules (`message-table-phone.md`) are unchanged.
- `workspace_guest.css` carries the same rules and its own `--pg-scrollbar-thumb` (`light-dark(#939393, #5e5e5e)`, the panel's two values), and now `overscroll-behavior-x: contain` as in the panel.

## Why?
- In a 20rem thread side panel a 334 px table sat in a 297 px frame: the last column was clipped and an overlay bar showed nothing, so the reader could not tell there was more.

## What pins it?
- `tests/narrow_column_css_test.php`.

Related: docs/memory/ui/dashboard-system-status-gauge.md, docs/memory/workspace/message-table-phone.md, docs/memory/workflow/look-narrowest-column.md
