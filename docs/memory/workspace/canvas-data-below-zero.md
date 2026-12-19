---
name: canvas-data-below-zero
description: How the data layer's chart draws values below zero (a Data view on a site page, the canvas, the Data panel): the zero line, the scale, columns down, lines and areas, the donut's dash
module: image_draw_data
---

## Why does it matter?
- Until the fix after the Data view hunt (#16032) every chart kind clamped a value to 0: a loss or a refund in a Data column drew a column of no height, a line flat on the baseline. Data columns may hold negatives; the agent canvas's own chart (`agent-canvas-chart.md`) still refuses them with 422 `chart_data` by design, and its code is apart.

## Which functions draw it?
- One drawing for every place: the model `M.dataScale()` / `M.dataMarks()` (`pg_image_editor_model.js`) and its PHP twin `pg_image_draw_data_scale()` / `pg_image_draw_data_marks()`; the site's Data view (`data-view.md`), the canvas and the Data panel's samples all use them.

## How is the scale chosen?
- `pg_image_draw_data_scale($lo, $hi, $steps)` gives step, lo, hi, below and above (gridlines under and over zero). No value below zero: exactly the old axis of 0..max (one more step when the top is near its last gridline), so every earlier drawing is unchanged to the hundredth. Nothing above zero either (all values 0; the draw floors the top at `1e-9`): 0 to 1 in one step, gridlines `0` and `1` (issue #16523; before, seven gridlines all `0`).
- A value below zero: the step is taken over max - min; each side gets whole steps, with the same one-more-step rule, so zero lies on a gridline. All values below zero: no step above zero.
- The zero line is drawn as the baseline; the other gridlines as grid; axis figures keep their minus (`-500`).

## How is each kind drawn?
- Bar: a column grows down from the zero line, rounded at its bottom. Grouped: each bar on its own side. Stacked: parts above zero stack up, parts below stack down, the last part below rounded.
- The figure stands over the highest column; when no column rises above zero, under the lowest (`-310`).
- Line and area pass below the zero line; an area fills to the zero line, not to the plot's foot.
- Donut: a slice has no share of a whole below zero. It is left out of the ring and of the centre total (the sum of the slices above zero); its legend line keeps its figure with the sign and shows `–` for the share. Chosen as least surprising: no wrong slice, the value still seen. A donut with no value above zero at all (all zero or all below) is the empty chart: the title and "No rows to show." (cases `donut_all_zero`, `donut_all_below_zero`).
- A plain table always wrote the sign.

## Where is it tested?
- Fixture cases `*_below_zero` in `tests/fixtures/canvas_data/layers.json` (a case may hold its own `rows`), held by `tests/image_editor_data_test.php` and `tests/image_draw_data_test.php`; the scale and its twin in `test_image_draw_data_scale*`; a site page's chart in `test_data_view_html_chart_below_zero`.
