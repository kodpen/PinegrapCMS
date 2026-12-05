---
name: bug-hunt-areas-legacy-bootstrap
description: The bug hunt in the Bootstrap 3 to 5.3.8 converter of a Legacy design (2026-12-05): what was fixed, what was read clean, what is left
module: legacy_bootstrap
---

## Which area was it?
- `includes/fn/legacy_bootstrap.php`: the class map, `pg_lbs_classes()`, `pg_lbs_visibility()`, `pg_lbs_tree()`, `pg_lbs_html()`, `pg_lbs_css()`, `pg_lbs_report()`, and the layout pass ([[legacy-bootstrap-map]], [[legacy-layouts-converter]]).

## What was fixed?
- A tree node or an HTML text tag hidden at one width (`hidden-xs` on a `td`, a `span`) was shown again as a block (`d-sm-block`): the cell left its row, the span broke its line. `pg_lbs_tree()` and `pg_lbs_html()` now give the tag's display (`pg_lbs_layout_display()`), as the layout pass did: `d-sm-table-cell`, `d-sm-inline`. A node with no tag is a block.
- An HTML text with its own script (`removeClass('hidden')`) got `d-none` for `hidden`, so its block never showed. `pg_lbs_html()` now reads the script's names (`pg_lbs_layout_script_names()`): a state name stays alone and counts as kept, any other is written beside its 5.3.8 names.
- A tag of HTML text with `>` inside a quoted value (`title="Next >"`) ended there, so its class and data attributes stayed Bootstrap 3. A quoted value is now read whole; a quote that never closes leaves the tag as written.

## What was read and found clean?
- The map's grid and offsets, visibility sets (visible, hidden, print), `in` beside its plugins, the icon twins and the `glyphicon` base, `btn-default` and `form-group` beside a name of their own, theme names, the list-inline items, the sheet walker (comments, strings, at-rules, `@media` nesting), the report's sums, a second pass on both starting sites' frames.

## What is left?
- `pg_lbs_css()` does not count an icon class of a selector as kept, though its docblock and [[legacy-bootstrap-map]] say so: counting would list several hundred names on the Themify sheet's row of the card, where the twinless ones keep working. Left for a decision on what the card shows.
- `hidden-xs` beside a class that gives its own display (`list-inline-item`, a theme's flex box) is shown again as the tag's display, which beats that class; 5.3.8 has no display "as before".
- A bare `badge` has no background in 5.3.8 (white text); a theme often styles `.badge` itself, so no name is added.
- The tree path adds no `nav-item`/`nav-link`, `form-select` or `dl-horizontal` columns as the layout pass does: the starting themes' menus use their own names.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/designer/legacy-bootstrap-map.md
