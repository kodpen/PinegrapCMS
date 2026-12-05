---
name: bug-hunt-areas-canvas-chart
description: Bug hunt of the Workspace canvas chart operation (canvas_chart.php, #13672): the eight faults fixed, the issue opened, what read clean
---

## Which area did the hunt read?
- `includes/workspace/canvas_chart.php` (the chart operation: check, numbers, axis, every kind's drawing) and `tests/workspace_canvas_chart_test.php`, with each kind drawn on every board by a probe of the texts against the viewBox.

## What did it fix (#13672)?
- A donut on a square or portrait board drew its legend below the board from the third slice: two legend columns, then a smaller donut and total.
- The legend of several series ran past the right edge on narrow boards: it wraps into rows.
- A slice thinner than the gap, or just over half the ring, was drawn as a bulge off the ring: the gap shrinks and each arc takes its own large-arc flag.
- An axis step of 0.25 read 0.3, 0.5, 0.8; a step of 0.01 read 0.0: the axis writes the decimals of its step.
- Values below one read 0.0 (0.012): two significant figures; 0.999 reads 1, 9,999.96 reads 10K.
- A figure tile's delta with the minus sign or an en dash (−4%) was drawn as a rise.
- Bar labels were all written, line labels one in twelve: a month of days overlapped. Labels thin by the widest one, the last always kept.
- `highlight` as the label's text ("Wed") was refused; it is taken as that label's place.

## What became an issue?
- #13675: axis labels of millions and more run off the board's left edge; the K-only format is decided in memory, so the suffixes need the architect.

## What read clean?
- The channel tone (`ws_canvas_chart_tone()`, OKLab steps, 3:1), the checks and refusal codes, the axis step and its spare top step, the line widths, the stacked and grouped bars, the sparkline and tile trends of a flat series.
