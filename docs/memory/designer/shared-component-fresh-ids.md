---
name: shared-component-fresh-ids
description: One shared component placed twice on a page: its slider, tabs or accordion get ids of their own in every later place, what is renamed and what stays
module: designer
---

## Why does the second copy get other ids?
- A slider's arrows, a tab, an accordion's head and a dialog's opener name their target by id. A shared component placed twice was drawn twice with the same ids, so the second copy's arrows moved the first copy.
- `_expand_shared_refs()` keeps the ids on the page so far (`pg_html_ids()`); `pg_shared_fresh_ids($part, $taken)` gives a component's taken ids the first free `<id>_2`, `_3`… and moves every name of them with it.

- A form widget placed twice, or its copy beside it, too (`_expand_system_widgets()`): "Support" pressed in the footer's copy chose in the form at the top. Other system widgets keep their ids.

## Which ids are renamed?
- Only one the component's own markup names: a label's `for`, `list`, a `#id` in `href` or a `data-` attribute, `aria-controls`, `aria-labelledby`, `aria-describedby`.
- A section's anchor stays, and so does an id that the component's own `<style>` or `<script>` names.
- The first place on the page always keeps its ids. A `#id` rule in the design's own stylesheet does not reach the renamed copy, as with an element duplicated in the Studio (`_sdCopyFreshIds()`): style it by a class.

## Tests?
- `tests/shared_component_twice_test.php`.

Related: docs/memory/designer/shared-component-model.md
