---
name: panel-frame-cost
description: What a panel screen costs to draw without graphics acceleration: the measure in the owner's browser (2026-12-21), what each effect cost, how to measure again
---

## What was measured?
- Owner's browser, 2560 x 1305 at 100 Hz, twelve cores, no WebGL context at all: the browser drew with the processor. The dashboard in the Glass card style, dark theme, the Settings window open over it (`#settings/workspace_assistants`).
- Untouched: 12 frames a second (median frame 80 ms, longest 150). Scrolling the window's form: 11. He saw it as 300 to 500 ms behind every scroll.
- The Pages list on the same browser: 100 frames a second untouched, 67 while scrolling. So the fault was that page, not the panel as a whole.

## What did each effect cost?
- Read off the open page: 36 visible elements with `backdrop-filter: blur(14px)` (every `.pg-dash-card` of the Glass style, `pg_dash.src.css`), three blurred canvases of the System Status card (`.pg-health-flow-*`), 340 running endless animations (`pg-health-cell`, one a square of the dial), 105 shadows, 8,900 elements.
- Each tried alone in the page, scrolling: the canvases' blur off, 12 (no gain); the 340 animations paused, 17; the animations paused and no `backdrop-filter`, 35; the animations running and no `backdrop-filter`, 39; nothing blurred at all, 38.
- So the blur behind the cards is the cost, three times over. The twinkle is cheap by itself; it is what makes the blurred cards draw again every frame, also while a window covers them.

## What follows?
- `backdrop-filter` over a large area is the one effect a software-drawn browser cannot afford; an endless animation under or over it makes it a cost of every frame.
- The backdrop of a drawer and the Settings window (`panel-drawer-backdrop.md`) was not the cause of that lag: the page behind was.
- Such a browser gets the light drawing by itself (`panel-light-draw.md`); a new blur or loop brings its twin (`panel-light-draw-census.md`). Owner's rule: `workflow/decisions-made-panel-26.md`.

## What did a covered page standing still give? (FL1, 2026-12-21)
- Sandbox, Chromium `--disable-gpu`, 1440 x 900, Glass dark, the Settings window open on General: 16 blurred cards and 179 running animations behind it. Before: 26 to 30 frames a second untouched, 25 to 30 scrolling (median 33 to 50 ms). After: 60 untouched and scrolling (median 17 ms); 0 blurred, 0 running while it is open.
- Same at 390 px and in light; Neon (no blur) stayed at 60. The dashboard itself, uncovered, stays at 26 to 37 in Glass: that is FL2's work. How it is built: `panel-covered-page-still.md`.

## And the other heavy screens? (2026-12-22)
- Sandbox, Chromium `--disable-gpu`, the class set by the probe, dark and light, 2560 x 1305: a Workspace channel with 150 messages, the Settings window's General form over the dashboard, the visual designer's new design. Each 60 frames a second untouched and scrolling (median and 95th per cent 17 ms). None is under 30.

## How to measure again?
- In the page: collect `requestAnimationFrame` intervals for three seconds, untouched and while moving the scroll box 12 px a frame; give frames a second, the median and the 95th per cent. Count what is drawn: computed `backdrop-filter` and `filter` other than `none` on visible elements, `document.getAnimations()` in state `running`.
- One effect at a time: a style element with `backdrop-filter: none !important`, `Animation.pause()`; restore after. A browser without acceleration: no `webgl` context, or one started with `--disable-gpu`.
- With acceleration on, the same page is fluent and shows nothing: a screen check on a developer's machine does not see this fault.

Related: docs/memory/ui/panel-light-draw-census.md, docs/memory/ui/panel-light-draw.md, docs/memory/ui/panel-covered-page-still.md, docs/memory/ui/panel-drawer-backdrop.md, docs/memory/ui/dashboard-v2-looks.md, docs/memory/ui/dashboard-v2-status-card-look.md, docs/memory/ui/dashboard-first-paint-cost.md
