---
name: designer-preview-as-hunt
description: The second bug hunt of the Visual Page Editor's "Preview as" (#16316, 2026-12-18): what was fixed, what read clean, what was left
module: designer_preview_render
---

## What did the hunt read?
- `includes/fn/designer_preview_render.php`, `designer_preview_as.php`, `pg_designer_preview_widgets()`, the `preview_widgets`, `preview_records` and `preview_record_open` actions, `pg_rec_edit_open()`, the core's `_sdPvAs*` and the part `style_designer_previewas.js`. The first hunt was #16043 (the checkout page rows).

## What was fixed?
- "Empty" dimmed the "Record" chooser while the server drew the chosen record (no record widget has "Empty"). `recordSet()` now dims only for a widget that has the case, the rule of `pg_preview_as_setup()` (`preview-as-bar.md`).
- A kept "Signed in" stayed drawn after the page lost the "Visitor" menu (an audience condition removed), and with no bar no Reset could leave it. The answer and the core now forget it and draw again (`preview-as-bar.md`).
- "Sold out" asked for a stock of exactly 0; an oversold product (below 0, which the catalog draws as sold out) was never found and a buyable product was drawn. The pick and the listing's order now ask `<= 0` (`designer-preview-as-server.md`).
- Tests: `tests/preview_as_check_test.php`, `tests/designer_preview_render_test.php`.

## What read clean?
- The chooser's search and the drawn record keep the operator's rights (`pg_preview_as_source_right()`) and the widget's own source: a chosen form record is held to its form and filters, a product to its group, an event to the calendars the operator may open. A caller who may not change widgets sends no settings (`pg_designer_preview_request_widget()`).
- The scope: the session is put back after each widget, also on a throw; the record view counter, the experiment and content counters run only in `get_page.php`; order preview, cart and checkout rows write nothing in a background render.

## What was left?
- `pg_preview_as_page_visitors()` offers "Signed in" on every page while the bar offers it only with an audience condition or a Data view for members. The server rule could follow the bar, but `pg_designer_preview_widgets()` (`includes/fn/designer.php`) was held by #16312; the editor-side fix covers what a person sees.
