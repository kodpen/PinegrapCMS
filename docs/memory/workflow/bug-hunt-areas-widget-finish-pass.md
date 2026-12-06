---
name: bug-hunt-areas-widget-finish-pass
description: Bug hunt of the system widget finish pass (includes/fn/widgets_finish.php), 2026-12-06, PR #PRNUM: two edit pencil faults around pg-hide-if-empty fixed; what read clean and what was left
module: widgets_finish
---

## What was the area?
- Given by a coordinator on 2026-12-06: `includes/fn/widgets_finish.php`, the pass every system widget render goes through (scope, markers, carriers, nonce, row positions, cut points, pg-hide-if-empty, the edit pencil, the strip), with conditions and lists as the pass resolves them. Memory: `designer/widget-finish-pass.md`, `widget-hide-if-empty.md`, `widget-conditions.md`, `widget-lists.md`.

## What did it fix?
- The pencil lost or keeping an empty box, in the kinds stage 4 judges (catalog, menu, ad region, calendar...): a record without a condition got its pencil at once in its first element; when that element was an empty `pg-hide-if-empty` box, stage 4 dropped it with the pencil (box judged by its value element) or the pencil, a link, kept it standing. `pg_sw_finish_holds_condition()` now defers the pencil for a record holding a marked element while such a widget renders.
- The same in the form views and comments, for a box filled by a list alone: an empty list leaves a cut point and the rerun drops the box, but the pencil was put in at once. The pencil now waits when the record holds a marked element and a list span.
- Tests: `test_widget_finish_edit_chip_waits_for_hide_if_empty`, `test_widget_lists_edit_pencil_past_an_emptied_box`. Output is unchanged whenever the first element stays: the same `pg_sw_insert_edit_chip()` runs on the record after the pass.

## What read clean?
- Span pairing with `strpos()` and `_pg_sw_finish_pair_end()` (same number nested, linear cost); a span's value read from its last carrier; several conditions and their join; operands as URL-safe base64.
- Cut points and the empty value element after a cut `pg-field-value` node; the strip of carriers, cut points and markers; forged markers of another nonce stay text.
- Row positions: nesting, the format suffix, tokens outside a row emptied; the early returns (no nonce, no position token).
- Stage order (positions, lists, conditions, attributes, pg-hide-if-empty, strip, pencils); the variant wait rule on the product page.

## What was looked at and left?
- `_pg_sw_finish_is_field_value()` also matches `data-class="pg-field-value"` and `pg-field-value-x`; `pg_sw_field_value()` reads classes the same way, so they agree. Not met in starters.
- A pencil whose first element is an empty marked box waiting hidden for a variant (`data-pg-empty-wait`) now sits in that hidden box; before, it kept the box shown empty. Only an editor sees it; not changed.
- In the judged kinds an element whose only content is an attribute placeholder (`{{token}}` in `_attrs`) is judged by the renderer before the attribute is resolved; rare, left.
