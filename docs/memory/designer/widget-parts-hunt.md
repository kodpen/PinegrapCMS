---
name: widget-parts-hunt
description: Bug hunt of where a system widget's blocks come from (2026-12-17, #16164): default parts, parts anywhere, their editor twins; three faults fixed, what read clean, what was left
module: widgets_parts
---

## What was read?
- `includes/fn/widgets_parts.php` (the placement rule, default, lead, tail and loop tail parts, the builders, the e-mail look), `includes/fn/widgets_parts_anywhere.php` whole, the callers in `_expand_system_widgets()`, `_render_tree_node()`, `get_page_content.php`, the cart and catalog renderers.
- Editor twins in `assets/js/style_designer.src.js`: `SW_DEFAULT_PARTS`, `_sdDefaultParts()`, `_sdPartTokenOf()`, `_sdPartHost()`, the lead, tail and loop tail twins, `_sdPartPlaced()`, `_sdPagePartsOf()`, `_sdPartRefusal()`, `_sdPartOffered()`, `_sdPlacePart()`, `_sdPartInfo()`, the widget load order.

## What was fixed?
- "Copy outside the widget" / "Move outside the widget" were offered for an element inside one of the widget's lists (a crumb, a related product's card). Outside the widget a part stands after the main loop, where no row fills its values: the site showed an empty card or crumb, and moving took it off the list.
- `_sdPartOffered()` now answers 0 below a list (`_sdListsAbove()`); the list itself, or a box holding it, still goes out whole. Test: `test_widget_parts_anywhere_designer_row_element_not_offered`.
- The editor's `_sdPartPlaced()` built its pattern from the token unescaped, so the dot of a list's name (`order.returns`) matched any letter: a field named `order_returns` counted as placing the returns card in the editor, not on the site. The token is escaped now, as `preg_quote()` does. Test: `test_widget_parts_anywhere_designer_placed_twin`.
- `pg_sw_default_parts_apply()` runs for every widget on every render and decoded, stripped of conditions and encoded the whole tree again for each check (about five times for an order view, two more in `pg_sw_default_loop_tails()`). The tree is now read without its conditions once; on a 300 KB order view tree the call went from 21 to 9 ms. No behaviour change; the existing tests cover it.
- The canvas menu's "Show in Overview" item had no icon: `bi-list-tree` is not a Bootstrap Icons name. It is `bi-list-nested` now, as in the other menus. Seen on the sandbox while checking the parts entries.

## What read clean?
- `pg_sw_placed()`: a binding, a literal `^^token^^` and an attribute `{{token}}` place; `show_if`, `show_if_2`, `show_if_3` and their params are taken out first; the "Show only when" flag (`eo_visible_if`) names a flag, never a token; the name is matched whole. Server and editor lists of default, lead, tail and loop tail parts match.
- Order of the load (parts, loop tails with the page's parts, leads, tails) equals the server's; a template placeholder gets none.
- Parts anywhere: a part of a widget the page does not draw, a widget drawn in a nested pass, two placements of one widget, no record: marker numbering and fences stay in step; leftovers go in `get_page_content.php`. Visitor rich text loses HTML comments (`pg_sanitize_rich_text()`), so no visitor writes a part marker.
- Escaping: part values go through the token fill; the raw `_html` tokens a part draws (`__gift_card_message_html`, `__return_*_note_html`, `__field_value_html`) are escaped or filtered where they are built.
- The variant script swaps the Cross-sell only inside the widget's form, so a Cross-sell moved out keeps its own design.

## What was left, and why?
- A `partOf` node inside a plain shared component: the server writes its marker and draws it from the widget's record, while the editor calls it "inside", says it shows nothing and does not count it in `_sdPagePartsOf()` (a moved Cross-sell is added back into the widget on its next save, then drawn twice). Which side is right is a product question.
- A breadcrumb content node (`content:breadcrumb`) becomes its part whole: a condition or flag the designer set on that node is lost (server and editor alike). Only trees saved before W16 hold such a node.
