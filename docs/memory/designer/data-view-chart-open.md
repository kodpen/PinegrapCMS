---
name: data-view-chart-open
description: The Data widget's chart as design elements: heading, legend list (data.series), drawing (section data_chart) and empty words; "Convert to design elements", what a saved chart keeps
module: widgets_lists_data, widgets_data_view
---

## What does an opened chart hold?
- The part bound `section = 'data_view'` stays the wrapper and holds `figure.pg-data-view`: a `figcaption` bound to `__data_heading`; a `ul` "Chart legend" (shown with `has_data_series`) with the list `data.series`; the drawing, a `div.pg-data-view-chart` bound `section = 'data_chart'` (`has_data_rows`); a `p` "No rows to show." (`no_data_rows`).
- The drawing is one element, sized as a picture. `pg_data_view_chart($read, true)` draws it without the heading and the legend; axis labels, values and a donut's own list of slices stay in it: they are data.
- `has_data_series` is off for one series, a donut and no rows, so they print no legend. `no_data_rows` follows the drawing: a donut with no value above zero is empty too.

## Which charts are opened?
- A layout that holds a `data_chart` part (`pg_data_view_widget_chart_open()`, twin `_sdDataViewChartOpen()`). A saved chart has none, keeps its one picture and prints byte for byte as before until "Convert to design elements" is chosen on the "Data view" part's panel (`_sdDataViewSectionToTree()`); one Undo takes it back.
- "Show as" › "As a chart" chosen in the panel builds the elements (`_sdDataViewChartTree()`, from `switchShow()`), as does the starter of a chart.
- Shown as a table or as JSON later, the elements stay in the layout and are not drawn; back to a chart they are there again.

## What is the list data.series?
- `includes/fn/widgets_lists_data.php`: one row a series, in the order drawn, with `__series_name` and `__series_mark_html` (a square of the text's size in the drawing's colour, following the theme). Its key is `data_table_id`, which the widget fills in the layout; the renderer publishes the rows, no query.

## What do visitors get when the table may not be read?
- What a closed chart gives: nothing for a visitor, the staff line inside the part for staff (`pg_data_view_widget_closed_view()`). No heading or legend stands around it.

## How does the canvas draw it?
- The drawing and the series come from `designer/preview_widgets`, asked with a small probe layout (`_sdDataViewChartProbe()`), so they are the designing person's own rows. Until the answer comes a sample stands there.
- The parts shown under a condition all stand on the canvas ("No rows to show." too), as in every widget.
- Drawn parts are put into, and hidden inside, the real element (`_sdWrapEl()`), not the canvas's wrapper: put beside it, the drawing had another width than on the page.
- The drawing cannot be deleted alone (`_SD_REQUIRED_SECTIONS`); heading, legend and empty words can.

## Where is it tested?
- `tests/data_view_chart_parts_test.php` (the closed chart unchanged, the tree beside the closed output, the flags, the PHP and script twins).

Related: docs/memory/designer/data-view-widget.md, docs/memory/designer/data-view-widget-canvas.md, docs/memory/designer/widget-lists.md, docs/memory/designer/bound-section-part-canvas.md
