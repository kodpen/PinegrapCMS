---
name: list-screen-phone
description: Panel list screens on a touch phone: toolbar and list fields at 16px (no iOS zoom), a tap outside hides a hover popover, bulk buttons on one scrolling line
---

## Why are toolbar and list fields 16px on a touch screen?
- Below 16px iOS Safari zooms the page in when a field takes the focus and leaves it zoomed. The toolbar search, the filter selects, the sort menu's select and quick edit fields were 14px (`form-control-sm`).
- `backend.src.css`, after the toolbar's narrow rules: under `(pointer: coarse)` every input (not checkbox, radio, range, colour), select and textarea of a `.pg-toolbar`, `#button_bar` or `.pg-list-table` takes `--pg-text-field-touch`. A mouse keeps 14px.

## What hides a hover popover on a touch screen?
- `pgTouchHidesTitlePopovers()` (`backend.src.js`, a capturing passive `touchstart` on `document`): a touch outside a shown popover or tooltip and outside its control (found by `aria-describedby`) hides it through `pgUI`.
- A shown one whose control was redrawn (a list row's SEO score once its analysis loads) has no control left: its box is removed.
- Before, the hover popovers of `pgBindTitlePopovers()` opened by a tap stayed over the screen until another opened.

## How do the bulk buttons sit on a phone?
- Below 768 px `.pg-list-table-actions` is one line (`flex: 1 1 12rem`, no wrap, scrolling sideways) beside the clear button and the count; Select all and the tools keep their line. The selected bar is two lines, the empty one one.
- Wrapped, the buttons grew the bar by up to four lines (Contacts) and pushed the tapped row 210 px down.

Pinned by `tests/list_screen_phone_test.php`.

Related: docs/memory/ui/list-table-layout.md, docs/memory/ui/panel-hint-tooltip-or-popover.md, docs/memory/ui/panel-text-size.md
