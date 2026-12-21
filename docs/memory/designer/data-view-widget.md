---
name: data-view-widget
description: The Data system widget (kind data_view, #15984): where it is registered, its layout's bound part, who it reads for and its staff line, the page cache
module: widgets_data_view
---

## Where is the kind registered?
- `pg_sw_type_labels()` and `SW_TYPES` (label "Data", icon `bi-bar-chart-line`), the band's label map, `_swTypeDefaults()` (show chart, kind bar, group none, columns [], where [], limit 0; no table), `_SW_NO_MESSAGES`, the starter in `_buildStarterTree()`, the branch in `_expand_system_widgets()`.
- Renderer: `_render_system_widget_data_view()` in `includes/fn/widgets_data_view.php` (loaded by `functions.php`); it loads `data_view.php` (`workspace/data-view.md`). The widget's panel: `data-view-widget-panel.md`.
- `tests/data_view_widget_test.php`.

## What does the layout hold?
- A chart or a ready table: one part bound `_bindings.section = 'data_view'` (`div.pg-data-view-place`, "Data view"). A new widget starts with designed rows (`data-view-widget-rows-editor.md`). The renderer replaces that part's children with the view; a layout without the part gets the view after it.
- On the canvas the part takes no typed text and cannot be deleted (Delete gives a toast); its hint reads "Data view (filled from the chosen Data table)" (`bound-section-part-canvas.md`, #16651).
- A view that prints nothing prints no layout either (`pg_data_view_widget_place()`): a visitor of a closed or refused table sees no heading around an empty box.
- Designed rows (`show: 'rows'`): no place part is filled; the layout's main loop prints once per row (`data-view-widget-rows.md`).
- Nothing in an e-mail. The widget only shows: it holds no rows and writes nothing.
- Owner (2026-12-19): the rows can also go on the page as JSON ("Only JSON", or "Also add as JSON" beside a chart or a table) so tools read them without scraping the table; Only JSON draws no layout (`data-view-widget-json.md`).
- Its colours and number form: `data-view-widget-look.md`.

## Who is a view read for?
- `pg_data_view_widget_viewer()`: a visit reads as the signed-in account (0 signed out). The staff line shows to a signed-in Manager or above (role < 3) on a real visit (`pg_sw_edit_chips_on()`).
- An editor's Preview always shows the staff line; "Preview as" signed out reads as nobody, signed in as the operator (the sample account has no id a table could name). The canvas reads for the person designing: `data-view-widget-canvas.md`.
- No table chosen: staff see "Choose a Data table for this view in its panel."; a visitor nothing.
- A refused view's staff line names the level: "Only signed-in members see this Data table." / "Only the people named under Site access see this Data table."; in a Preview drawn signed out, when the operator would see it, "Choose Visitor › Signed in in the bar above to see it." follows (`pg_data_view_staff_line()`, #16077; before, "Visitors who may view this Data table see it here." for every level).

## What does the page cache see?
- Signed-in pages already bypass the cache (`platform/page-cache-gate.md`). A view whose table shows only to members or named people, read by a signed-in visitor, also calls `pg_page_cache_personal('data_view')` (`pg_data_view_widget_personal()`).
- An anonymous visitor of such a view gets nothing of it and the page stays `cacheable`; a view open to everyone stays cacheable, its rows as old as the cache: a table's write clears no page.

## What about a blog post?
- On a blog's record page the widget shows the same output on every post. Inside a post's text it waits for the product's own rich text editor (`workflow/decisions-made-product-246.md`).

## Licence
- `widgets_data_view.php` is of the Pinegrap Artifacts family (`core/artifacts-family-licence.md`), listed in `license-editors.txt`.

Related: docs/memory/designer/data-view-widget-canvas.md, docs/memory/designer/bound-section-part-canvas.md, docs/memory/workspace/data-view.md, docs/memory/designer/data-view-widget-panel.md, docs/memory/workspace/data-site-overview.md, docs/memory/designer/system-widget-change-checklist.md
