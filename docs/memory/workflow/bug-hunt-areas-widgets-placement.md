---
name: bug-hunt-areas-widgets-placement
description: Bug hunt of a system widget's per-placement content (widgets_placement.php, 2026-12-08): what was read, the three faults fixed in pg_sw_placement_clean(), what was left and why
module: widgets_placement
---

## What was read?
- `includes/fn/widgets_placement.php` whole: the keys per kind, `pg_sw_placement_clean()`, `pg_sw_placement_narrow()`, the marker and its decode, `pg_sw_placement_group_within()`.
- Where it is used: `_render_tree_node()` (marker before the reference), `_pg_shared_refs_replace()` (kept before a system widget only), `_expand_system_widgets()` (decode, narrow before the renderer), the editor twin `_swPlacementKeys()` / `_swPlacementSet()` and the "This placement" section.
- The renderers it narrows: the form list's filters and order (`pg_sw_form_list_filter_sql()`, `_resolve_order`), the catalog listing's group and count, the calendar's calendars (`_pg_sw_calendars()`) and upcoming count.

## What was fixed?
- A product group id above 100000 was cut to 100000 like a count: the placement listed another group or none. An id is now kept as stored (up to the column's range); counts are still capped at 100000.
- An order by a form field whose name holds a space, a hyphen or a Turkish letter ("Ürün adı") was dropped: only `[A-Za-z0-9_]` was taken, while the editor offers every field. Now any name a form field may have (100 characters, no control character, none of `^ & [ ] < > /`); the renderer still orders only by a field the form has.
- A menu or ad region name was measured in bytes (100): a Turkish name of 51 to 100 letters was dropped and the placement showed the widget's menu. Now 100 characters, as the names are stored.
- Tests: `tests/widget_placement_test.php` (group id, order by form field, multibyte names).

## What read clean, and why was it left?
- Narrowing: a count never above the widget's (upcoming default 10 matches the renderer), a group only the widget's or under it (enabled groups only, a disabled group in between keeps the widget's), calendars only among the widget's, filter rows added after the widget's own; more than 50 rows in all close the list, never widen it.
- A forged or broken marker: strict base64, a failed JSON gives no values, every value cleaned again on decode.
- A huge count typed in the editor reaches PHP as a float; one past the integer range is dropped and the widget's own count stands, never a widening.
