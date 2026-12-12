---
name: details-panel-rule
description: The one structure rule of a list's details panel ("Detaylar"): name, buttons with their names, pictures, lines without hairlines, SEO last; empty and dash-only values left out
module: list_table
---

## Why is there a rule?
- Owner (2026-11-04): the details panel of the new lists looked scattered. The File Manager's panel was only ever a stopgap that other screens copied. Every details panel now follows this one rule.

## What is the rule?
- Owner (2026-12-08, `workflow/decisions-made-product-185.md`): the panel takes the sections of `ui/list-modern-drawing.md`. Built by #14286.
- Sections, always in this order:
  1. a header strip: the word "Detaylar" (`lang('Details')`) and the close button;
  2. the record's name as the heading (the list's first column);
  3. the row's buttons (the actions column) under the name, each a `pg-button pg-button-sm` with its icon and its name (its `aria-label` or tooltip as a `pg-btn-label`), closed by a line in `--pg-list-table-line`;
  4. its pictures (image columns), without a label;
  5. one line per other column, in the user's column order: a fixed label column (`--pg-list-table-label`, 8rem, small muted text) and the value beside it, `padding-block: 0.3125rem`, no hairline between lines;
  6. the fragment a cell names (`data-pg-details-load`, the SEO analysis): the last section, the column's heading as a `pg-group-label` over it, a line above (`ui/list-seo-details.md`).
- A column whose cell shows nothing (no text, image, icon, field or link) or only a dash (`-`, `–`, `—`, `cellDash()`) is left out; it is never shown as an empty line or a dash.
- Spacing: 0.75rem between sections; values wrap, never overflow.
- Below 1024 px the sheet takes the same sections. A phone card (below 768 px) uses the same label width and keeps its own rule (`list-table-phone.md`).

## Where is it built?
- `detailsSections()` in `assets/js/pg_list_table.js` (Node test `test_list_table_js_details_sections`) sorts the columns into the sections; `showDetails()` draws them (`.pg-list-table-details-title`, `-actions`, `-pictures`, `dl`, `-load`); the look is the `.pg-list-table-details` block of `backend.src.css` (`tests/look_list_screens_test.php`). A list needs nothing of its own to follow it.

## Does a button in the panel ask before it posts?
- Yes. The panel copies the cells' markup, so the handler `backend.src.js` binds to row buttons at page load never reaches a copy. `showDetails()` binds `detailsAsk()` to every copy with `data-confirm-content`: it asks through `pgConfirmClick()` (a `.no-submit` one is asked by the document's handler). Before, Delete in the Backup Manager's panel removed a backup unasked (bug hunt Backups, 2026-12-12; Node test `test_list_table_js_details_copy_asks_the_question`).

Related: docs/memory/ui/list-table-layout.md
