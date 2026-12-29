---
name: list-screen-phone
description: Panel list screens on a touch phone: toolbar and list fields at 16px (no iOS zoom), a tap outside hides a hover popover, the selection bar's rows (bulk buttons on one scrolling line, tools never wrap)
---

## Why are toolbar and list fields 16px on a touch screen?
- Below 16px iOS Safari zooms the page in when a field takes the focus and leaves it zoomed. The toolbar search, the filter selects, the sort menu's select and quick edit fields were 14px (`form-control-sm`).
- `backend.src.css`, after the toolbar's narrow rules: under `(pointer: coarse)` every input (not checkbox, radio, range, colour), select and textarea of a `.pg-toolbar`, `#button_bar` or `.pg-list-table` takes `--pg-text-field-touch`. A mouse keeps 14px.

## What hides a hover popover on a touch screen?
- `pgTouchHidesTitlePopovers()` (`backend.src.js`, a capturing passive `touchstart` on `document`): a touch outside a shown popover or tooltip and outside its control (found by `aria-describedby`) hides it through `pgUI`.
- A shown one whose control was redrawn (a list row's SEO score once its analysis loads) has no control left: its box is removed.
- A callout a switch folds out (`.collapse.popover`: an event's reservations, a page type's options) has no control either, but is part of the form: it is left out (`:not(.collapse)`). Before, on a phone a tap anywhere outside it, Save included, took it off the page with its fields.
- Before, the hover popovers of `pgBindTitlePopovers()` opened by a tap stayed over the screen until another opened.

## How does the selection bar sit on a phone?
- Below 768 px the bar never wraps its tools: Select all at the left, Columns and Details at the right, one line at every text size. Details is an icon like Columns, its name kept for a screen reader (visually hidden `.pg-btn-label`).
- There Select all shows its label whole or, where the row is short (fr, de, es on the Audit trail at 390 px; 320 px; a larger text size), its icon alone: the label goes to a line outside the button and stays its name. Before, "Tout sélectionner" read "T…". The count ends in an ellipsis only after that (fr, 320 px); the cross and the tools keep their width.
- A list with no bulk action (Audit trail) draws the selected bar in one row: the cross, the count, Select all, the tools (`.pg-list-table-actions:empty` is hidden). Before, one picked line took three rows on the owner's phone (#13289).
- A list with bulk actions (Contacts) keeps two rows: the cross, the count and `.pg-list-table-actions` (one line, `flex: 1 1 0%`, scrolling sideways), then Select all and the tools after a line-wide `::after` break. Wrapped, the buttons grew the bar by up to four lines and pushed the tapped row 210 px down.
- From 768 px nothing changes.

Pinned by `tests/list_screen_phone_test.php`.

Related: docs/memory/ui/list-table-layout.md, docs/memory/ui/panel-hint-tooltip-or-popover.md, docs/memory/ui/panel-text-size.md
