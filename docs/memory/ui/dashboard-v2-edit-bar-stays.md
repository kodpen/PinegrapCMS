---
name: dashboard-v2-edit-bar-stays
description: New dashboard edit mode: the edit bar sticks under the top bar, the side panel under it, "Unsaved changes" under the title, the phone band and its preset row (DG1)
---

## Why does the bar stay?
- Owner (2026-12-01): scrolling back up for every Save was tiring. Before DG1 the bar stood at the top of the page and scrolled away with it.

## How does it stick?
- `.pg-dash > .pg-dash-bar` (`pg_dash.src.css`) is sticky 8 px under the panel's top bar (`--pg-navbar-h`), z-index 5: above the cards, under an open menu.
- `watch()` in `pg_dash_edit.js` (started on entering, stopped by `unwatch()` on leaving) sets `is-stuck` from the scroll (card ground under the edit tint, `--pgd-stuck-shadow`) and `--pg-dash-bar-h` on `#content` from a ResizeObserver.
- `--pg-dash-bar-h` places the side panel's sticky top and the cards' `scroll-margin-top` in edit mode, so a card moved with the keys or a grip reached with Tab lands under the bar.

## How does the side panel stay?
- Only while it stands beside the cards: `@container pgdash (min-width: 60.5rem)` (36rem of cards, the 1.5rem gap and its 23rem; under that the work row wraps it below them). Sticky 12 px under the bar, `max-height` the window's rest, `overflow-y: auto`, `overscroll-behavior: contain`.

## What does the line under the title say?
- The hint until `dirty()` (the leave warning's own test) is true, then "Unsaved changes" with an amber dot (`.pg-dash-bar-status`, `role="status"`, string `unsaved`). Undoing every change brings the hint back.
- `showStatus()` runs on hook("changed"), on the greeting and status changes and after any click, change, input, key or pointerup in `#content` (a look pick or a drag end tells no hook).
- "Saved" is still the switch row's 4 s chip: Save closes edit mode, so the bar is gone.

## And on a phone?
- See `dashboard-v2-phone-look.md`: the band sticks with the short title, the status line, Cancel and Save; Preset and Back to default are a row of the page under it.

## What checks it?
- `tests/dashboard_v2_layout_test.php` (`test_dashboard_v2_edit_bar_and_side_panel_stay`), `tests/dashboard_v2_phone_test.php`. Seen on the sandbox at 1440 and 390 px, light and dark (#12830).

Related: docs/memory/ui/dashboard-v2-edit-mode.md, docs/memory/ui/dashboard-v2-side-panel.md
