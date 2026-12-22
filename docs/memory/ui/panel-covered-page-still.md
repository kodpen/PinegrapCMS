---
name: panel-covered-page-still
description: While the Settings window, a drawer or a dialog is open, <html> carries pg-page-covered; the page behind pauses its endless animations and draws no backdrop-filter
---

## What happens while a window covers the page?
- `<html>` carries `pg-page-covered` from a dialog's or drawer's `show` event to its `hidden` event: the Settings window, every `.drawer` (the bell, the Workspace task drawer, the phone sheets) and every `.dialog`.
- Under it the endless animations outside an open window pause (`animation-play-state: paused`), the System Status dial's twinkle and the parts drawn with `::before` / `::after` among them, and `.pg-dash-card`, `.pg-dash-face-card` and `#content[data-panel-backdrop]` draw no `backdrop-filter`.
- The window itself and its content are untouched: the rule skips `dialog`, `.drawer` and their descendants, so the card style previews inside the Settings window keep their blur.
- The page is under the scrim (`panel-drawer-backdrop.md`), so nobody sees the change; the figures are in `panel-frame-cost.md`.

## Where is it?
- `assets/js/pg_ui.js`: `coverSet()` counts the open elements, each once, so a drawer closing over the Settings window does not clear the mark.
- An element taken out of the page without its `hidden` event drops out at the next change, one disposed or closed by the browser at once (`dialog-escape-asked-again.md`). Listens on the document to both Bootstrap 6 and 5 event names; a `show` a screen prevented does not count, nor a dialog that did not open or opened beside the page (`modal: false`, `:modal` read right after `show`). `pgUI.covered()` gives the count.
- `assets/css/backend.src.css`, the last block of `@layer custom`. `!important`: an element's own `animation` shorthand resets the play state, and the card styles' blur rules in `pg_dash.src.css` are more specific.
- `tests/pg_ui_page_covered_test.php` runs the counter under Node and reads the rule.

## What must a new endless animation bring?
- Its selector in the `html.pg-page-covered :is(…)` rule (the lists for `::before` and `::after` stand apart), in the same PR; the test reads every source the light drawing's census reads and fails on one that is not named. The loading curtain's and the leaving bar's (`.pg-preloader-bar`, `.pg-leave-bar`) go on: they say a page is on its way.
- An animation played once is never paused. The first rule paused all of them, and an entrance starts at opacity 0: a Workspace message that came in under an open drawer (`.ws-msg-in`) and the briefing's text (`pg-brief-in`) stayed unseen until it closed.

## What does it leave alone?
- A menu, popover or tooltip: they do not cover the page.
- The main menu's phone drawer (`.software-menu-backdrop`, not a `.drawer`).
- A first-run dialog open on load (the dashboard's purpose question on a new site) marks the page like any other.
- The dial's canvases: `pg_health_flow.js` paints about 30 frames a second under a window too (a script's loop, not reached by the rule).

## What about a script that draws?
- The stylesheet rule cannot reach a script's loop, so an endless `requestAnimationFrame` or timer drawing on the page asks for the class itself: it ends while `<html>` has `pg-page-covered` and a `MutationObserver` on the class wakes it.
- `assets/js/pg_health_flow.js` (the System Status dial) is the only such loop in the panel (every timer and frame loop searched 2026-12-22): about 75 canvas clears a second under a window before, 0 now (#17533). A new size or theme still paints its one frame. `tests/health_gauge_flow_covered_test.php` runs it under Node.
- Left running: clocks and counts that change a text once a second or slower, polls, a call's speaking marks and its background picture (others see it), and loops inside a window (the image editor, the slide show).

## Why?
- Owner (2026-12-21, `workflow/decisions-made-panel-26.md`): a page covered by a window stands still. Measured in his browser without graphics acceleration, the blurred Glass cards redrawn every frame by the dial's twinkle cost two thirds of the frames under the Settings window.

Related: docs/memory/ui/dialog-escape-asked-again.md, docs/memory/ui/panel-frame-cost.md, docs/memory/ui/panel-drawer-backdrop.md, docs/memory/ui/dashboard-v2-status-card-look.md
