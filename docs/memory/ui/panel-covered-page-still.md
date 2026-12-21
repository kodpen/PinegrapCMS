---
name: panel-covered-page-still
description: While the Settings window, a drawer or a dialog is open, <html> carries pg-page-covered; the page behind pauses its endless animations and draws no backdrop-filter
---

## What happens while a window covers the page?
- `<html>` carries `pg-page-covered` from a dialog's or drawer's `show` event to its `hidden` event: the Settings window, every `.drawer` (the bell, the Workspace task drawer, the phone sheets) and every `.dialog`.
- Under it every element outside an open window pauses its animations (`animation-play-state: paused`), the System Status dial's twinkle among them, and `.pg-dash-card`, `.pg-dash-face-card` and `#content[data-panel-backdrop]` draw no `backdrop-filter`.
- The window itself and its content are untouched: the rule skips `dialog`, `.drawer` and their descendants, so the card style previews inside the Settings window keep their blur.
- The page is under the scrim (`panel-drawer-backdrop.md`), so nobody sees the change; the figures are in `panel-frame-cost.md`.

## Where is it?
- `assets/js/pg_ui.js`: `coverSet()` counts the open elements, each once, so a drawer closing over the Settings window does not clear the mark; an element taken out of the page without its `hidden` event drops out at the next change. Listens on the document to both Bootstrap 6 and 5 event names; a `show` a screen prevented does not count. `pgUI.covered()` gives the count.
- `assets/css/backend.src.css`, the last block of `@layer custom`. `!important`: an element's own `animation` shorthand resets the play state, and the card styles' blur rules in `pg_dash.src.css` are more specific.
- `tests/pg_ui_page_covered_test.php` runs the counter under Node and reads the rule.

## What does it leave alone?
- A menu, popover or tooltip: they do not cover the page.
- The main menu's phone drawer (`.software-menu-backdrop`, not a `.drawer`).
- A first-run dialog open on load (the dashboard's purpose question on a new site) marks the page like any other.

## Why?
- Owner (2026-12-21, `workflow/decisions-made-panel-26.md`): a page covered by a window stands still. Measured in his browser without graphics acceleration, the blurred Glass cards redrawn every frame by the dial's twinkle cost two thirds of the frames under the Settings window. Plan step FL1 of `plans/panel-fluent-drawing.md`.

Related: docs/memory/ui/panel-frame-cost.md, docs/memory/ui/panel-drawer-backdrop.md, docs/memory/ui/dashboard-v2-status-card-look.md
