---
name: system-status-gauge-flow
description: System Status gauge's flow, the animation of its bar on both dashboards (pg_health_flow.js): data drifting under a slit, pace by score, red on a failed security check, light by card style, cost
module: health_gauge
---

## What is the gauge's flow?
- The bar reads as a slit cut in the card: one sheet of lit squares drifts under it, up and to the right, and its light leaks out round the slit. Owner (2026-12-02): approved from an HTML trial, settings in `workflow/decisions-made-product-150.md`.
- `assets/js/pg_health_flow.js` lays four canvases into `.pg-health-dial`, under `svg.pg-health-gauge`: `.pg-health-flow-bloom`, `-glow`, `-halo`, `-cells`. Its first frame puts `is-flowing` on the dial and `backend_health_flow.src.css` then hides the SVG's squares, halo, glow and bloom. The groove, the hairline and the readout stay SVG (`system-status-gauge-layers.md`).
- Without the script, under forced colours or when a frame throws (`data-pg-health-flow="off"`) the SVG gauge stays whole.

## What does the script read?
- From the dial, written by `pg_health_gauge($score, $palette, $alert)`: `data-pg-health-score` and `data-pg-health-alert="1"`.
- From the stylesheet (`getComputedStyle(dial)`): the bar's stops `--pg-health-s1..s4`, so the score's band, the palette and the theme reach it, and `--pg-health-flow-floor`, `-shade`, `-rim`, `-flare`, `-alert`. A `MutationObserver` on `<html>` sees a theme switch.

## How fast, and when red?
- Pace on one curve, `score² / 3600 + 7 × score / 120 + 7 / 18` viewBox units a second: 1.0 at a score of 10, 4.0 at 50, 9.0 at 100.
- `pg_system_status_security_problem($checks)` (pure) is true for a check of group `security` in state `fail`; a warning or another group never counts. Both screens pass it as `$alert`.
- A marked dial flares about three squares red at a spell's height (about 2 s of every 7 s) whatever the score, and the red leaks into the glow. Never a red bar. `--pg-health-flow-alert`: `#ff3b3b` dark, `#dc2626` light.

## How strong is the light?
- Dark card: glow .825, halo .66, bloom .594. The script breathes the glow and the bloom in its paint (5.1 s, 7.1 s); no CSS animation runs on a canvas.
- Light card: dim squares lifted (floor .34), none whitens (flare 0), glow .21, halo .22, no bloom.
- New dashboard card styles (`pg_dash.src.css`): Flat and Aurora as above; Neon glow .9, bloom .9, light glow .42; Glass glow .585, bloom .386. "Lights and shadows: Off" hides the flow's glow and bloom, never the squares or their halo.

## How is it loaded?
- `pg_health_gauge_flow_script()`, printed after the gauge by widget 2 and by the card, fetches the bundle `pg_health_flow.min.js` once. Printed again by a card drawn again (`window.pgHealthReload`) it only calls `window.PgHealthFlow.mount()`; the script drops a gauge whose dial left the page.
- It is apart from `pg_health_gauge()`: the address carries the file's time (`?v=`), and the gauge's markup is compared with fixtures.
- List files: `includes/asset_lists/js/pg_health_flow.txt`, and a line of `css/backend.txt` for the stylesheet (`core/panel-stylesheet-sources.md`).

## What does it cost, and when does it stop?
- One `requestAnimationFrame` loop a page, drawing about 30 frames a second, the three blurred canvases every other frame. Measured on the new dashboard (576×334 canvas): about 0.5 ms of script a frame, 15 ms a second; the fault of #3592 was 207 ms a second.
- A dial off screen is not drawn (`IntersectionObserver`); with none in sight, or under a window (`panel-covered-page-still.md`), the loop ends.
- Reduced motion: one still frame, no loop; a theme switch draws it again.
- A resize or a new pixel ratio rescales the canvases (`ResizeObserver`, window `resize`).

## What pins it?
- `tests/health_gauge_flow_test.php`: the mark, the loader, the lists, the names script and stylesheet share, the pace's three points. The paint was checked in a browser: both dashboards, both themes.
- The gauge fixtures of `tests/dashboard_v2_status_test.php` were written again for the dial's score attribute. #12990.
