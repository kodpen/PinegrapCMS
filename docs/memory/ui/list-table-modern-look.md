---
name: list-table-modern-look
description: The modern look of the table driver lists (2026-12-08): 14 px, the name leading, quiet row buttons and ghost bulk buttons drawn by the driver, the shown row's accent edge
module: list_table
---

## Who decided, and from what?
- Owner (2026-12-08, `workflow/decisions-made-product-185.md`): the lists are built as `ui/list-modern-drawing.md` draws them (#14286). Before, rows took the page's 16 px and the row buttons were framed and coloured.

## What size and colours do the rows take?
- The whole list (`.pg-list-table`) reads at `--pg-text-base` (14 px): rows, the phone card and the details panel; a part with a size of its own keeps it (heading 12 px, buttons and foot 13 px).
- The name leads: the first cell in `--pg-fg-body`, its `a[data-pg-open]` in `--pg-weight-strong` without an underline. A cell of figures (`td.text-end`) keeps `--pg-fg-body`; every other cell reads `--pg-fg-2`.
- From 768 px no standing line beside the sticky name and actions columns on body rows; the heading row keeps its bottom line. The shown row keeps its tint and takes `inset 3px 0 0 var(--pg-accent)` on its first cell. The last row has no bottom line.

## How are the row buttons drawn?
- The driver gives every `.btn` of an actions-kind column the look's classes, one way for every list (`Driver.lookButtons()`, `buttonLook()`, `tests/list_table_js_test.php`): `pg-icon-button pg-icon-button-sm` when it shows no words, `pg-button pg-button-ghost pg-button-sm` when it does.
- What stays: its name (`aria-label`, tooltip), the hook classes a screen's script reads, a badge. What goes: `btn`, its sizes and variants, `theme-*`, outer margins.
- 2 px apart, `--pg-fg-3` at rest, `--pg-fg-body` while the row is pointed at, holds the focus or is shown. Rows loaded later are drawn the same way.
- A list whose row buttons are not `.btn` keeps its own; the old 28 px `.btn` rule stays for them.

## How are the bulk buttons drawn?
- Each `.btn` of the bar's `.pg-list-table-actions` becomes `pg-button pg-button-ghost pg-button-sm` in `--pg-fg-body`; one with `theme-danger` also takes `is-deleting` and reads `--pg-tone-rose-text`.

Related: docs/memory/ui/list-table-layout.md, docs/memory/ui/details-panel-rule.md, docs/memory/ui/list-modern-drawing.md
