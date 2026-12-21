---
name: panel-fluent-drawing
description: Plan (2026-12-21): the panel stays fluent in a browser without graphics acceleration; steps FL1 a covered page stands still, FL2 the light drawing, FL3 the census and its test
priority: 7
---

## Why?
- Owner (2026-12-21, `workflow/decisions-made-panel-26.md`): the panel must be fluent on a device without a graphics card. In his own browser the dashboard drew 12 frames a second and the Settings window over it scrolled 300 to 500 ms late.
- Measured (`ui/panel-frame-cost.md`): 36 Glass cards with `backdrop-filter: blur(14px)`, drawn again every frame by the System Status dial's 340 endless animations; without the blur 38 frames a second.

## Which steps?
- FL1 (S) A page covered by a window, drawer or dialog stands still.
- FL2 (M) A browser that draws in software gets the light drawing.
- FL3 (S) Every blur and endless animation of the panel has its light twin, held by a test.

## What does FL1 change?
- While the Settings window, a `.drawer` or a `.dialog` is open, `<html>` carries one class (set and cleared where they open and close, counted so a second one does not clear it early).
- Under it: the dial's cells pause (its `is-paused` rule), every endless animation of the page behind pauses (`animation-play-state: paused`), and `.pg-dash-card` and the panel backdrop draw no `backdrop-filter`. The window's own content is not touched.
- The page is under the scrim, so the look does not change in a way a person names; a screen check at 1440 and 390 px, both themes, Glass and Neon, shows it.
- Measure as the memory file says, before and after, in a browser started without acceleration; the figures go into the PR and the memory file. About 150 lines. Any time.

## What does FL2 change?
- A small inline script in the panel's head, before the stylesheets draw: no `webgl` context, or a renderer named SwiftShader, llvmpipe or Basic Render, sets `pg-light-draw` on `<html>`; the answer is kept for the browser session so the probe runs once.
- A second way in: `prefers-reduced-transparency: reduce` gets the same rules by media query.
- Under it, on every panel and Workspace screen: no `backdrop-filter`, no element whose only work is a blur (`.pg-health-flow-bloom`, `-glow`, the acrylic look's frosted menus and popovers take their plain surface). A card style keeps its colours, edge and shadow; Glass shows its tint at a higher opacity so text stays readable without the blur behind it.
- Endless animations stay unless FL3's measure names one: the twinkle cost little once the blur was gone.
- No setting and no text: the person's switch stays Lights off (`ui/dashboard-v2-looks.md`). Not for the public site or the designer's canvas, whose effects are the site's own.
- Screen check with the class forced on: the dashboard in all eight card styles, both themes, 1440 and 390 px; the acrylic look's menu and popover. Contrast of Glass text is read with the look's tool. About 400 lines. After FL1.

## What does FL3 change?
- Census of `backdrop-filter`, `filter: blur` and `animation-iteration-count: infinite` in the panel's and the Workspace's stylesheets (`backend.src.css` holds 30 `backdrop-filter` lines, `pg_dash.src.css` 3): each gets its `pg-light-draw` twin or a line saying why it needs none (a spinner).
- A test reads the sources and fails on a new one without a twin; `tools/check_look.php` is the place if it fits its rules.
- The three heaviest screens after the dashboard (the Workspace channel, the visual designer's panel chrome, Site Settings) are measured as the memory file says, with the class on; a screen under 30 frames a second gets its cause written as a step here. About 300 lines. After FL2.

Related: docs/memory/workflow/decisions-made-panel-26.md, docs/memory/ui/panel-frame-cost.md, docs/memory/ui/panel-drawer-backdrop.md, docs/memory/ui/dashboard-v2-looks.md, docs/memory/ui/dashboard-v2-status-card-look.md
