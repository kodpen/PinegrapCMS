---
name: bug-hunt-areas-widgets-parts-anywhere
description: Bug hunt of read-only record parts placed outside their detail widget (2026-12-08): the moved Cross-sell drawn twice fixed (parts handed over before default parts), what read clean, what was left
module: widgets_parts_anywhere
---

## Which area was hunted?
- `includes/fn/widgets_parts_anywhere.php` whole and its callers: the marker in `_render_tree_node()`, `_expand_system_widgets()` (collect, inject, take, place, nested passes), the leftover sweep in `get_page_content.php`, the three detail renderers' found / not-found paths, the editor twins (`_sdPartRefusal()`, `_sdPartInfo()`, `_sdPlacePart()`, `_sdPlacementOnPage()`, the overview labels). Memory: [[widget-parts-anywhere]], [[widget-parts-anywhere-editor]].

## What was fixed?
- A product view's Cross-sell moved out with "Move outside" showed twice on the site: `_expand_system_widgets()` gave the default parts (`pg_sw_default_parts_apply()`) before it handed the page's parts to the widget, so the widget tree placed no `product.related` list and the default Cross-sell was added to its main loop beside the part.
- `pg_sw_away_hand()` now collects and injects the parts first; a part also gets the default part of an old token, as inside the widget. Test: `test_widget_parts_anywhere_moved_cross_sell_is_not_added_again`.

## What read clean?
- Marker and key order across nested passes (collect and place count the same markers), a widget placed twice, two detail widgets, a part placed twice, parts of a widget drawn only in a later pass, page-fact conditions around the marker, escaping (values pass the widget's own tokens; base64url cannot close the comment), a deleted field's token (swept as inside the widget), the editor's labels (escaped).
- No record: a part shows what its widget shows. Product and event views draw their layout with empty values when nothing is found (the widget's own blocks hide by `event_found` / `__not_found_message`), and a form record view keeps only its not-found nodes unless "hide when not found" is off; a part follows the same rule.

## What was left?
- The editor adds the default Cross-sell back into the widget tree when it loads it (`_sdDefaultLoopTails()`, `style_designer.src.js`, held by open PRs): issue #14588. Until it lands, saving that widget in the designer writes the block back.
- The variant switch redraws the Cross-sell from the widget's tree (`_civ_cross_sell_part_html()`): a moved-out part's own design changes give way to the default part's on a switch. Not changed: no report, and the redraw reads no page tree.
- `pg_sw_away_read_only()` reads the structure only: a part bound to a raw token that draws a control (`__variant_picker`, `__product_choice_options`) is drawn. Not changed without a case that breaks.
