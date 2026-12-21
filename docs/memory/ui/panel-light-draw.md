---
name: panel-light-draw
description: A browser that draws in software, or asks for less transparency, gets pg-light-draw on <html>: no backdrop-filter, no blurred dial layers, opaque floating surfaces, Glass tint stronger
module: output
---

## When does a page get the light drawing?
- `pg_light_draw_script()` (`includes/fn/output.php`), printed by `output_control_panel_header_includes()` right after the theme script and before the first stylesheet, so the first paint is already light. Every panel and Workspace screen and the visual designer's panel chrome carry it; the public site and the designer's canvas (a frame of the site) do not.
- It puts `pg-light-draw` on `<html>` when WebGL gives no context, or its renderer (`WEBGL_debug_renderer_info`, else `RENDERER`) names SwiftShader, llvmpipe or Basic Render (Microsoft Basic Render Driver). A probe that throws counts as a graphics card.
- The probe's answer is kept in `sessionStorage` under `pinegrap light draw` (`'1'` / `'0'`): one probe a browser session; its context is released at once with `WEBGL_lose_context`.
- `prefers-reduced-transparency: reduce` gives the same class, read on every page (not stored) and followed on change. One class for both ways in keeps one set of rules.
- No setting and no text: Lights off on the dashboard stays the person's own switch (`dashboard-v2-looks.md`).

## What does it change?
- `assets/css/backend.src.css`, its own section at the end of `@layer custom` ("The light drawing"), apart from the settings-pane section: every element, `::before`, `::after` and `::backdrop` computes `backdrop-filter: none !important`. One universal rule, so a blur added later is covered too.
- `--pg-surface-float` becomes `var(--pg-surface-1)` (opaque) on `<html>` and on every nested `[data-bs-theme]`: palettes, pickers, the save bar and the floating popovers were 86 % opaque over their blur.
- The acrylic look's frosted menus and popovers (`.advanced-visuals .menu.backdrop`, `.popover.backdrop`): `--bs-bg-opacity: 1 !important` (the user menu sets its own 0.86 from `#header`), their plain surface.
- The System Status dial's blurred layers are not drawn: `.pg-health-layer-glow`, `-bloom` (SVG) and `.pg-health-flow-glow`, `-bloom` (canvases with an inline `filter: blur`) get `display: none !important`. The halo, the bar and the squares stay, as with Lights off.
- `pg_dash.src.css`, last block: Glass cards and Glass face previews take `--pg-surface-1` at 90 % (light) and at 84 % under the `--pg-surface-hi` sheen (dark), up from 62 % and 4.5 %. Edge and shadow are untouched; other card styles never blurred and are not touched.
- Endless animations stay: once the blur is gone the dial's twinkle costs little.
- Glass text read on the sandbox at 1440 px: muted text 4.72:1 light, 6.02:1 dark against the drawn card; body text 14.5:1 and 13.7:1.

## How do I see it?
- Force it: `document.documentElement.classList.add('pg-light-draw')`, or `sessionStorage.setItem('pinegrap light draw', '1')` and reload; `'0'` and reload to clear a probe's answer.
- Measured (2026-12-21, sandbox, Chromium `--disable-gpu`, which the probe marked by itself as SwiftShader; Glass, 1440 px, dashboard uncovered, 179 animations running): 22 to 32 frames a second without the class, 60 with it, both themes; 0 blurred elements. How to measure: `panel-frame-cost.md`.
- `tests/panel_light_draw_test.php` runs the probe under Node against fake WebGL, storage and media answers, checks it sits before the first stylesheet and is ES5, and reads the rules.

## Why?
- Owner (2026-12-21, `workflow/decisions-made-panel-26.md`): the panel stays fluent on a device without a graphics card. Measured: the Glass cards' `backdrop-filter` was the cost, three times over. Plan step FL2 of `plans/panel-fluent-drawing.md`; FL1 is `panel-covered-page-still.md`.

Related: docs/memory/ui/panel-frame-cost.md, docs/memory/ui/panel-covered-page-still.md, docs/memory/ui/dashboard-v2-looks.md, docs/memory/ui/panel-drawer-backdrop.md
