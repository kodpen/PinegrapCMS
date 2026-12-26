---
name: translation-widget-fixed-labels
description: The labels a widget writes into its own attributes (the catalog path's aria-label "breadcrumb"): how they are said in the page's language and kept out of the missing texts
module: widgets_parts
---

## Why did a translated page with a path stay noindex?
- The nav around the catalog path carried the fixed English `aria-label` "breadcrumb": neither a text the site translates nor a wording of the software (the key is "Breadcrumb"), so it counted as a missing text and the page answered `noindex` for good under the "reviewed" policy (issue #21119, PR #21139).

## How is the label said now?
- The stored word stays `breadcrumb`, in the PHP part and its editor twin (`_sdPartCatalogBreadcrumb()`), so a saved label is never frozen in the language of the person who saved it. The Studio's starters save it with every new Catalog Listing and Catalog Item widget; no migration touches the saved trees.
- `pg_sw_say_labels()` (`includes/fn/widgets_parts.php`) gives it `lang('Breadcrumb')` after `pg_sw_default_parts_apply()`, in `_expand_system_widgets()`, the door every widget render passes. A site with one language has the label in its own language too.
- It names the attribute in the node's `_softwareAttrs`; `pg_tr_node_fields()` skips the attributes named there, so the translation neither looks the label up nor counts it.
- `pg_tr_walk_tree()` skips the stored label the same way: the Translations screen no longer lists "breadcrumb". A translation a site had given it is no longer used.

## Which labels are taken for the default?
- `pg_sw_breadcrumb_label_at()`: a `nav` whose `aria-label` is exactly `breadcrumb` and which holds the `catalog.crumbs` list, the old inner token or the `breadcrumb` section binding.
- Any other value is the designer's: drawn as typed, listed and translated as every text of the page. So is the label of a breadcrumb put in from the palette, which is no widget's path.

## Do other widget labels have the fault?
- No (2026-12-25): every `pg_sw_part_*` and default tree read under Turkish with `pg_tr_node_texts()`, and the `_attrs` of the PHP starters by eye; all others are written with `lang()`. A new label in a widget's `_attrs` goes through `lang()`; one the editor also saves needs the way above.

## Tests
- `tests/breadcrumb_label_language_test.php` draws a saved tree over an SQLite store (`tests/helpers/breadcrumb_label_run.php`).

Related: docs/memory/designer/widget-default-parts-breadcrumb.md
