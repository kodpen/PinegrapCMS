---
name: tree-search-find-replace
description: Find & Replace over designer trees: the Designer Pages, Visual Designs and Shared Components scopes, how each writer saves a tree, pages held in the designer
module: tree_search
---

## Which trees does Find & Replace read?
- Three scope types: Designer Pages (`page_tree_json` not empty, Recycle Bin left out, link to the page), Visual Designs (`style_tree_json` of a design that a page outside the Recycle Bin draws for want of its own tree, `pg_tree_search_design_where()`, link `edit_system_style.php?id=`) and Shared Components (`system_region_config IS NULL`, link `edit_system_style.php?component=`). Each matching piece of a text is one row.
- Candidate rows: LIKE over the JSON for a plain term (`pg_tree_search_like_safe()`, its limits in `tree-search-text-pieces.md`); else every tree is read and the PHP count decides.

## How does a replace write a tree?
- Replace: `pg_tree_search_replace()` changes only those texts, piece by piece; the tree is written whole. A page: `pg_tree_search_save_page()` draws the body again (`generate_style_code_from_tree()`, session messages set aside as in the rebuild), sets modified time and user, a stale SEO score, a revision (`publish`, seeded first when the page has none), `pg_tr_owner_saved()`.
- A page someone holds in the designer (`pg_collab_may_edit_page('', id)`) is not written and is named in a notice. A component: `tree_json`, `updated_at`, `pg_tr_owner_saved('shared')`.
- A link's address in a tree, a node's or one inside an inline text, is not replaced (it is not a text); edit it in the designer.
- A design: `pg_tree_search_save_design()` writes it through the designer's own `save_system_style()` with the row's stored settings (tree, `style_code` drawn again; assets, look, meta tags left alone) and one `update` audit line.
- Then each page of the design without its own tree is drawn again: `page_tree_code` with the page's name, a seeded and a `publish` revision with the design's tree, `pg_tr_owner_saved()`. Those pages keep no tree of their own; a page with its own tree is left to Designer Pages, so it changes once.
- A design is not written when one of those pages is open in the designer: that editor's next save would store the old words as the page's own tree. Named in the same notice.
- Why (issue #16227, PR #16248): no scope read `style.style_tree_json`, so words drawn on those pages were found by site search but not by Find & Replace; a replace in `style_code` alone was lost on the next save (#13975).

## Tests?
- `tests/tree_search_test.php` (texts, replace, source pins) and `tests/tree_search_design_test.php` (the design scope and its writer on a fake database). The design scope was run on a sandbox: find, replace, page revisions, the site page.

Related: docs/memory/designer/tree-search.md, docs/memory/platform/find-and-replace-architecture.md
