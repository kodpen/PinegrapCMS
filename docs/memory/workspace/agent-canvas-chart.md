---
name: agent-canvas-chart
description: The chart canvas operation (canvas_chart.php): kinds, data, boards, how the server draws it by the guide, which value it writes (highlight), the refusals
---

## What does the chart operation take?
- `{op: chart}` in a canvas edit (route, MCP tool, `edit_canvas`), or `chart` instead of svg on POST `/workspace/channels/{id}/canvases`, or `draw_canvas`'s `chart` (a JSON object in a string). Built in #9467.
- kind (bar, stacked_bar, line, area, donut, sparkline, figure_tile), theme dark or light (light by default), board card (default), slide, square, portrait or story; title, subtitle, note; labels and values, or series of up to five {name, values}; highlight, a label's text or its place from 0 (#13672); format en or tr (`agent-canvas-chart-numbers.md`).
- Which value is written: a bar or stacked bar writes the highlighted label's total, the highest when there is no highlight; a line or area writes each series' value at the highlighted label, its end value when there is none. One reader (`marked()`) serves the three. A highlight naming no label, or a place past the labels, is refused (`chart_data`) for every kind.
- Architect (2026-12-19, agent channel note 39): line and area charts write the highlighted label's value as the bar does, because the operation says it writes the highlighted value and the chart must do what it says.. The end's value stays beside its dot; any other point gets its dot (id `mark`) and its value above it, centred, as a bar's value sits above its bar.
- A figure tile and a sparkline have their own boards (600 x 360, 600 x 120) and take label, value, values; a tile also delta and vs.

## How is it drawn?
- `ws_canvas_chart_check()` checks and fills the defaults; `ws_canvas_chart_svg()` writes SVG by `ws_canvas_guide_values()` (`agent-canvas-guide.md`), in base units under a viewBox scaled to the board, each part a top-level element with an id.
- Owner (2026-11-14, message 2955, asked which line width): "Kalın: 6". Lines are 6 on a scaled board (3 px at the channel's half size), a tile's or sparkline's trend 3 on its own board; the axis takes one more step when the top value would end near the top gridline, so its label has room.
- Numbers and axis labels: `agent-canvas-chart-numbers.md`.
- A donut on a narrow board puts its legend in two columns, then shrinks the donut and its total, when one column would run past the board (on a wide board too when the head is tall); a series legend wraps into rows. A tile's delta starting with -, − or – is a fall.
- Long words stay on the board (#16783, `canvas-chart-hunt.md`): a title, subtitle or note wraps (tspans, one text layer); a label under the plot is moved in; a donut legend label is cut with an ellipsis (kept apart when alike: `agent-canvas-chart-words.md`); a tile's or sparkline's words shrink to 14 (a tile's figure 32), then are cut, and a sparkline's trend starts after its words.
- How words are measured and how the head gives way to the plot: `agent-canvas-chart-words.md`.
- It is laid in as the svg operation with layers split: the whole canvas anew (on several scenes the open one, `agent-canvas-scenes.md`), texts as text layers in `g:Inter`, marks as svg layers. Redrawing with changed data is the same operation again.
- The test opens every kind's document with the editor's `M.canvasOpenDoc()` in Node (`tests/workspace_canvas_chart_test.php`).

## Which colour does a chart take?
- A one-series chart takes the channel's colour at a tone that reads on its board; several series and the donut keep the guide's palette (`agent-canvas-chart-colour.md`).

## What is refused?
- 422 on operations (edit) or chart (create), codes `chart_kind`, `chart_theme`, `chart_board`, `chart_words`, `chart_data` in `ws_canvas_edit_error_text()`: a negative or non-number value, a series whose length is not the labels', more than five series, a donut of more than six slices or of several series, a line or area of one label, a highlight outside the labels.
