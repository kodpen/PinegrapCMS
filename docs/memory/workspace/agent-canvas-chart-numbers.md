---
name: agent-canvas-chart-numbers
description: How the chart canvas operation and the data layer write numbers: the K / M / B / T steps (tr B / Mn / Mr / Tn), the carry, the limit, axis decimals, the PHP and JavaScript twins
---

## Which steps does a chart's number take?
- Numbers: whole below 10,000; from there one suffix per step of a thousand, en K / M / B / T, tr B / Mn / Mr / Tn (`31.2K` / `31,2 B`, `1.5M` / `1,5 Mn`, `1.2B` / `1,2 Mr`, `3.4T` / `3,4 Tn`); below one, two significant figures. Architect (2026-12-05, #13675): before, only K was known and `1,500,000K` ran off the board.
- A value that rounds to 1,000 of its step is written in the next (`999,960` is `1M`); the limit 1e15 is `1,000T` / `1.000 Tn`. A value over a bar, a line's end, a tile or a donut keeps one decimal at most.

## How is an axis label written?
- An axis label keeps the decimals its step needs, two at most, without trailing noughts (`250K`, `1M`, `1.25M`); below 10,000 it writes the step's decimals (0.25, 0.50). Labels sit right-aligned at `x0 - 14` in the 64-unit gutter; the longest (`1.000 Tn`) stays on the board. Axis labels are thinned by the widest label so none overlap, the last always kept (#13672).
- A chart whose values are all 0 counts its axis up to 1 (0, 0.2 … 1), so its gridlines do not all read 0; a value of -0 is kept as 0 (#16783).

## Which functions write it?
- `ws_canvas_chart_number()` in `includes/workspace/canvas_chart.php` (the chart operation, `agent-canvas-chart.md`); its `$decimals` is the axis step's, null for a value.
- The data layer (`pg_image_draw_data_format()`, its twin `M.dataFormat()`) takes the same steps; its axis (`$axis` / `axis` argument) keeps up to two decimals without trailing noughts at every size (`0.25`, `1.25M`). `tests/image_draw_data_test.php` and `image_editor_data_test.php` compare the three; `workspace_canvas_chart_test.php` checks the longest labels stay on the board.
