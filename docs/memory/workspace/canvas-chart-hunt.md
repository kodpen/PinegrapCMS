---
name: canvas-chart-hunt
description: Bug hunt of the chart canvas operation (canvas_chart.php, canvas_guide.php, #16783): eight faults fixed, what read clean, what was left
---

## Which area?
- `includes/workspace/canvas_chart.php` and the guide it reads (`canvas_guide.php`); callers read only (`canvas_edit.php`, `api_canvas.php`, `canvas_ai.php`, the split). Tests `tests/workspace_canvas_chart_test.php` and `tests/workspace_canvas_chart_hunt_test.php`.

## What did it fix?
- A bar, stacked bar, line or area of all zeros wrote 0 on every gridline (the axis ran to 1e-9); it now counts up to 1.
- U+FFFE or U+FFFF in a title, label or series name made the SVG unparsable, so the operation failed; they are now left out (markup, `&` and quotes were already escaped).
- A title, subtitle or note longer than about 45 / 80 / 120 characters ran off the card; they now wrap (`agent-canvas-chart.md`). Their wrapping then took the plot's room on a square board (plot flipped, donut of negative radius): the head now loses lines to keep the plot's room (#16842, `agent-canvas-chart-words.md`).
- The first or last label under bars or a line, when long, reached past the board's edge; it is moved in and its neighbours thinned.
- A tile's label, figure and vs and a sparkline's label and figure ran off the board or over the trend ("Monthly active users" already reached the trend); they now fit.
- A long donut legend label ran into its count; it is cut with an ellipsis.
- A value of -0 (JSON `-0.0`) would be written "-0" on PHP 7; it is kept as 0.

## What did the follow-ups fix?
- #16842: a head at its allowed lengths (120 / 160 / 160) on the square board left the plot upside down and a donut a negative radius; lines are now cut with an ellipsis to keep the plot's room, and a donut's size is clamped.
- #16843: every character was measured as 0.56 em, so CJK titles and labels ran off the board; a wide character now counts as two (about 1 em). Latin and Turkish words measure as before (`tests/workspace_canvas_chart_hunt_test.php`).

## What read clean?
- Every kind's checks and refusals (missing, empty, string, negative, NAN, INF, over 1e15 values; lengths that differ; six series; a donut of seven slices or two series; a line of one label; a highlight by text that matches nothing or out of range; unknown board, theme or format), and each refusal's `lang()` text in `ws_canvas_edit_error_text()`.
- Numbers: K / M / B / T and the tr forms, the carry at 999,950 → 1M, 9,999.95 → 10K, 1e15, en and tr separators, axis decimals for 0..0.3; a string value such as "1.500" is refused.
- Colours: channel colour missing, invalid or `#abc` gives the guide's first; the lightened or darkened tone meets 3:1 on both boards.
- A donut of one 100% slice or with 0 slices, a bar of 0, a stacked bar with a 0 part, every board's size and viewBox, unique ids of the parts.

## What was left?
- A line or area chart ignores `highlight`: it always writes the last value, though the operation's text says the highlighted label's value is written. Behaviour, left as is.
- Values below about 1e-15 are written 0.0, and an axis of values below 1e-6 reads 0 on each gridline: no real data is that small.
- A multi-series legend entry of an empty name draws a key with no words; a tile's `values: []` is refused while leaving it out is not.
