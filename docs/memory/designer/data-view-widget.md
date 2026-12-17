---
name: data-view-widget
description: The Data system widget (kind data_view, #15984): where it is registered, its layout's bound part, who it reads for, the staff line, the page cache, the canvas view and its sample
module: widgets_data_view
---

## Where is the kind registered?
- `pg_sw_type_labels()` and `SW_TYPES` (label "Data", icon `bi-bar-chart-line`), the band's label map, `_swTypeDefaults()` (show chart, kind bar, group none, columns [], where [], limit 0; no table), `_SW_NO_MESSAGES`, the starter in `_buildStarterTree()`, the branch in `_expand_system_widgets()`.
- Renderer: `_render_system_widget_data_view()` in `includes/fn/widgets_data_view.php` (loaded by `functions.php`); it loads `data_view.php` (`workspace/data-view.md`). The widget's panel: `data-view-widget-panel.md`.
- `tests/data_view_widget_test.php`.

## What does the layout hold?
- One part bound `_bindings.section = 'data_view'` (starter: `div.pg-data-view-place`, named "Data view"). The renderer replaces that part's children with the view; a layout without the part gets the view after it.
- A view that prints nothing prints no layout either (`pg_data_view_widget_place()`): a visitor of a closed or refused table sees no heading around an empty box.
- Nothing in an e-mail. The widget only shows: it holds no rows and writes nothing.
- A chart is drawn on the data layer's light palette (the description sets no `theme`), so on a dark page it reads as a white card.

## Who is a view read for?
- `pg_data_view_widget_viewer()`: a visit reads as the signed-in account (0 signed out). The staff line shows to a signed-in Manager or above (role < 3) on a real visit (`pg_sw_edit_chips_on()`).
- An editor's Preview and the canvas (`pg_preview_as_viewer()` preview) always show the staff line; "Preview as" signed out reads as nobody, signed in as the operator (the sample account has no id a table could name).
- No table chosen: staff see "Choose a Data table for this view in its panel."; a visitor nothing.

## What does the page cache see?
- Signed-in pages already bypass the cache (`platform/page-cache-gate.md`). A view whose table shows only to members or named people, read by a signed-in visitor, also calls `pg_page_cache_personal('data_view')` (`pg_data_view_widget_personal()`).
- An anonymous visitor of such a view gets nothing of it and the page stays `cacheable`; a view open to everyone stays cacheable, its rows as old as the cache: a table's write clears no page.

## What does the canvas draw?
- `_sdAppendDataView()` after the ghost records: inside the bound part, an inert `sd-ghost` box holding what `designer/preview_widgets` returns for the widget's settings with an empty layout (so only the view comes back), fetched 400 ms after the settings change and cached per widget by its settings.
- With no table, or until the answer arrives, a sample bar chart with "Sample chart: the chosen Data table is drawn here as the site shows it." Never in the tree JSON.
- `pg_designer_preview_widgets()` needs no branch: the renderer reads the Preview's viewer itself.

## What about a blog post?
- On a blog's record page the widget shows the same output on every post. Inside a post's text it waits for the product's own rich text editor (`workflow/decisions-made-product-246.md`).

## Licence
- `widgets_data_view.php` is of the Pinegrap Artifacts family (`core/artifacts-family-licence.md`), listed in `license-editors.txt`.

Related: docs/memory/workspace/data-view.md, docs/memory/designer/data-view-widget-panel.md, docs/memory/workspace/data-site-overview.md, docs/memory/designer/system-widget-change-checklist.md
