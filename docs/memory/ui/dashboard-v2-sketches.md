---
name: dashboard-v2-sketches
description: The new dashboard's Add card sketches (DG4): twenty kinds drawn as inline SVG in pg_dash_panel.js, five palette tones, the 28 by 13 dot world of map and regions, which card takes which kind, the test
---

## How is a sketch drawn?
- `pg_dash_panel.js`: `sketches{}` maps each kind to the SVG markup of the drawing's board 2 (`dashboard-gallery-drawing/gallery.html`; removed once built, in git at `592ad1f18a`); `sketch(kind)` puts it in a `<svg class="pg-dash-sk" viewBox="0 0 112 56">` inside the 74 px `.pg-dash-sketch` box (10 px corner, the field colour). The markup is the script's own, never data.
- A kind the script does not know draws `rows`.

## Which tones colour it?
- Classes inside the SVG, coloured in `pg_dash.src.css` under `.pg-dash-sk`: `g`, `m`, `k` (ground, middle, ink: `--pgd-muted` at 24, 46, 78%), `a` (the accent `--pgd-chart-1`; `o1`-`o3` at .72, .48, .28 for the rest of a series), `lv` (`--pgd-live`, for "now" alone), `fd` (the field, for cut-outs); stroke twins `gs`, `ms`, `as`, `as1`, `ts`, `gs5`, `as5`, `gs7`, `as7`; `af` is the line's area.
- A card's category never colours its sketch; light and dark follow the `--pgd-*` palette.

## Which kinds are there?
- line, bars, funnel, rows, check, timeline, rings, avatars, chat, note, boxes, tiles, cells, week, map, regions, live, gauge, flow, lanes (`pg_dashboard_v2_sketches()` in `includes/dashboard/v2/gallery.php`, in this order).

## How is the world drawn?
- `WORLD` is 13 strings of 28 characters, `#` for land; a dot is a round-capped zero-length stroke at (2 + 4 column, 4 + 4 row), class `wd`.
- `map` lays three accent bubbles on it; `regions` lights the land dots inside four rectangles of the grid (`wa`, full, `o1`, `o2`, `o2`).

## Which card takes which kind (board 3)?
- check: launch, firstweek, starthere, mytasks. rows: queue, mail, waiting, orders, offers. chat: ai, comments. rings: goals, files. funnel: pipeline, recovery. timeline: activity. flow: flows. boxes: pins, content, subs. note: notes.
- line: visitors, fx. map: visitmap. live: engagement. tiles: gsearch. bars: ga, firewall, shop. avatars: team. week: week. cells: calendars. regions: salesmap. lanes: ops, packing. gauge: perf.
- `subs` is not on board 3 and keeps `boxes`.

## What holds it?
- `tests/dashboard_v2_gallery_test.php`: the script's `sketches{}` keys equal the list, every card's kind is in it, board 3's kinds per card, the rows fallback.
