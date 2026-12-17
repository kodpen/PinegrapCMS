---
name: data-on-site-widget
description: Plan data-on-site, steps DT4 to DT6 in detail: the Data system widget, its description, the site reader, the SVG chart and HTML table, the page cache, the widget's panel
---

## What does the widget hold? (DT4, DT5)
- A system widget of kind `data_view`, label "Data". Its `system_region_config` holds a description in the Design Canvas data layer's shape (`ui/image-editor-data-layer.md`): `table`, `show` (chart or table), `kind`, `label`, `values`, `group`, `sort`, `dir`, `format`, `title`, `colours`, `legend`, `limit`.
- Two fields more: `columns` (a table's columns in order, 12 at most) and `where` (three conditions at most, `workspace/workflow-tables-conditions.md`).
- It holds no rows and writes nothing.

## How is it read and drawn? (DT4)
- `includes/fn/data_view.php`. `pg_data_view_check($cfg)`: `pg_image_draw_data_check()` and the two fields.
- `pg_data_view_rows($table, $cfg, $user_id)`: refused unless `pg_data_site_may(…, 'view', …)`. It reads through a site reader, not `ws_canvas_data_rows()` (that one asks a team reader), and only the columns that both the table's `site_rules.columns` and the description name. Cells are shaped as `ws_canvas_data_cell()` shapes them.
- A chart: `pg_image_draw_data_layer_marks()` gives the marks; a new pure `pg_data_view_svg($marks, $w, $h)` writes them as SVG text (`poly`, `line`, `text` with its anchor) with `role="img"` and a `<title>`, the text in the page's own font. No chart library, no picture file, no Imagick.
- A table: an HTML `<table>` with a caption and column heads, 100 rows at most, numbers and dates by the description's `format`.
- A closed or refused table prints nothing for a visitor; staff see one muted line saying why.
- Tests red first: every case of `tests/fixtures/canvas_data/layers.json` as SVG, a closed column never in the output, each level of view.

## How does the page cache see it? (DT5)
- View open to everyone: the page stays cacheable and its rows are as old as the cache (`PAGE_CACHE_TTL`, off unless set; `platform/page-cache-gate.md`). A table's write clears no page.
- View for members or named people: an anonymous visitor's page prints nothing of it and stays cacheable; a signed-in visitor's page is never cached.

## How is it added to the designer? (DT5)
- The kind in `pg_sw_type_labels()` and `SW_TYPES` in step, `_swTypeDefaults`, the branch in `_expand_system_widgets()`, `_render_system_widget_data_view()` in `includes/fn/widgets_data_view.php`, the ghost, `pg_designer_preview_widgets()`, the canvas sample (`designer/system-widget-change-checklist.md`).
- Screen check: a page with a chart and one with a table, signed out and in, a phone's width, dark.

## How is the widget's panel put together? (DT6)
- Top to bottom: "Data table", a picker of the tables the person reads whose View is open to the site; with none, a line saying where Site access is opened.
- The segment "Chart" / "Table". For a chart: the kind as sample cards, "Labels" (one column), "Values" (five at most), "Group", "Sort". For a table: "Columns" as an ordered check list.
- Then "Rows" (the limit), "Filter" (three conditions), "Title", "Colours" from the design's tokens.
- Only columns the table opens to the site are offered. Each control writes through `_patchSysCfg()`.
- Screen check: the panel for a chart and for a table, the canvas, a phone's width, dark.

## What about a blog post? (not a step)
- The widget on a blog's record page shows the same output on every post. Inside a post's text it waits for the product's own rich text editor (`workflow/decisions-made-product-246.md`).

Related: docs/memory/plans/data-on-site.md
