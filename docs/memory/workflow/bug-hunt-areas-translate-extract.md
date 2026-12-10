---
name: bug-hunt-areas-translate-extract
description: The bug hunt of the front-end translation extraction (2026-12-10): the texts a page, a shared component or a system widget draws, read from the layout tree; what it fixed and what it read clean
module: translate
---

## What did the hunt read?
- `includes/translate/extract.php` whole, against what the renderer draws: `pg_tr_render_props()` / `pg_tr_condition_props()`, `_render_tree_node()`, `_render_extra_attrs()` / `_pg_node_title_attrs()`, the placed-component helpers `pg_co_place_texts()` / `pg_co_apply()`, and `pg_tr_uses_rewrite()`.

## What did it fix?
- An element's Title, or its Tooltip while that is on, is drawn as its `title` attribute on content, semantic, container, row and col nodes, but was never extracted: it stayed in the source language. `pg_tr_node_fields()` now gives the drawn one as `_prop:title` or `_prop:tooltipTitle` (none when the Attributes panel has a `title`, which is `_attrs:title`).
- The `_prop:` prefix reads and writes the plain prop (`pg_tr_field_get()` / `pg_tr_field_set()`) and keeps it out of the language mark, as an attribute. The editor's Translate section labels them "Title" and "Tooltip". A component's `title` stays its heading text.
- The words a value condition compares with on a custom HTML block, a placed component or a region were never extracted, though the renderer reads them in the page's language on every node: the condition compared a translated value with the source word. `pg_tr_walk_tree()` and `pg_tr_node_segments()` now add their `_cond:` texts (`pg_tr_node_cond_texts()`), not their other props, which those nodes do not draw.
- A placed component's own text with a tag carrying a worded attribute (a link's aria-label) lost the attribute: `pg_tr_place_segments()` kept only the field `text`. It keeps `text@<attribute>#n` too.
- Tests: `tests/translate_extract_test.php`.

## What was read and found clean?
- Shared components and menus met through other components (a widget in a header) are extracted once a turn through the memo and referenced from the page (`page_ref`), so the prune keeps them.
- `pg_tr_uses_prune()` removes nothing when no page is translatable, and only the uses: strings and translations stay for a restored page.
- A menu's item names, a widget's settings texts and the page's comment label, title and description are stored under their own owners and kinds.

## What was fixed after it?
- A place's own picture description (alt) was drawn but never extracted: `pg_co_place_texts()` gave only text fields (issue #14852). It now also gives a picture field whose place value has a non-empty `alt` (`kind` `picture`), and `pg_tr_place_segments()` stores only its `alt`, under the placing node's id and the field's id. A place that keeps the component's alt gives none.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/core/translation-attribute-texts.md, docs/memory/designer/widget-condition-panel.md
