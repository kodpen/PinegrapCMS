---
name: bug-hunt-areas-widget-parts
description: Bug hunt of system widget default parts (includes/fn/widgets_parts.php), 2026-12-05, #13612: no fault found; what read clean and what was looked at and left
module: widgets_parts
---

## What was the area?
- Given by a coordinator on 2026-12-05: `includes/fn/widgets_parts.php` (where a system widget's blocks come from: `pg_sw_placed()`, default parts built from design elements, saved trees binding old tokens, the order view's timeline and status badge) and `tests/widget_default_parts*_test.php`. Start file `designer/widget-default-overview.md`.

## What did it fix?
- Nothing: no fault survived a check against the code, the renderers and the decisions. The 71 tests of `php tools/test.php widget_default` pass; `check_bindings.php` and `check_canvas_samples.php` are clean.

## What read clean?
- `pg_sw_placed()`: conditions taken out, whole-name match (a longer token or list source never places a shorter one), JSON and decoded trees alike.
- `pg_sw_default_parts_apply()`: old token, section binding and content type each become their part; tail cards (returns, legal documents, KVKK) read the tree as it was before any card was added, so the KVKK card never doubles the legal documents card; the lead breadcrumb is read again after the parts; a template placeholder gets nothing; an e-mail gets the inline look and the stars as characters.
- `pg_sw_part_host()` against `_render_content_html()`: paragraph, heading (its `tag`), span and text keep their tag and classes; other nodes move into a `div`.
- Every token a part binds is filled by its renderer (old tokens excepted); the status badge's stages match `_pg_order_status_stage()`; the timeline's kinds match the order view's events; values are escaped once (the order view fills pre-escaped static values raw).
- Cart gift card and schedule controls: names, required, limits and the start date's `min` match the old block and `cart_action.php`, which also refuses a past start date.

## What was looked at and left?
- A row token (`__item_form_data_html`, `__item_gift_card_html`) placed outside the main loop: whether the row block is added to the loop depends on whether anything else in the tree needed a part. Outside an item the block draws nothing, so nobody sees it.
- A box holding several gift card or schedule controls with their labels side by side: every label without `for` points to the first control (`pg_sw_cart_gift_card_label_for()`), as `pg_sw_form_label_for()` does for the product form. The parts give each field its own box.
