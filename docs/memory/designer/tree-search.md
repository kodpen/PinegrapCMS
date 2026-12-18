---
name: tree-search
description: Site search (simple mode) and Find & Replace read designer page trees and shared component trees: which texts, how a replace writes a tree, what is left out
module: tree_search
---

## Why?
- A page or common region converted to the visual designer keeps its words in a tree, not in `pregion`/`cregion` rows. Simple site search and Find & Replace read only those rows, so a converted site lost its search (open item of `classic-regions-in-designer.md`; plan step LD3, #6257).
- The advanced site search was not affected: `update_search_index.php` indexes the drawn page, shared components included.
- The file manager's "where is this used" already scanned `page_tree_code`, `page_tree_json` and `shared_components.tree_json`.

## Which texts of a tree are read?
- `pg_tree_search_texts()` (`includes/fn/tree_search.php`): the node fields the site translation reads, `pg_tr_node_fields()` (content text, semantic text but in `pre`/`code`/script, component titles, `alt`, worded attributes), without `_cond:` operands. Never classes, ids, bindings, bound samples, code nodes, the component name snapshot or a link's address.
- A `shared_ref` has no children in a stored tree; its component is read from its own row.
- Each text is read in pieces (inline words and worded attributes, a sentence around its places): `tree-search-text-pieces.md`.

## What does site search count?
- `get_search_results.php`, simple mode: for each searchable page, beside its page region rows, the words of `pg_page_tree_json()` and of the components it places, nested ones once each (`pg_tree_search_plain_text()`: inline markup removed, plain texts as typed). Components are read once per request (`pg_tree_search_components()`, system widgets left out).
- The visual editor's Search Results widget (`_pg_sw_search_collect_one()` in `includes/fn/widgets.php`), simple mode, counts the same words: the tree of `pg_page_tree_sql_expr()` (its own, else its design's) and its components. Before, it read `page.page_tree_json` only, so a page whose words sat in a placed component or in its design's tree was not found.
- The widget's classic pages query applies `pg_page_region_read_sql()` like the legacy page: stale region rows of a converted page are no hit and no excerpt (#7688).
- A candidate page is pre-selected with LIKE over its tree, or by placing a component whose words match (`pg_tree_search_matching_components()`, then `pg_tree_search_shared_ref_sql()`: `"sharedId":N` as a number or a string).

## What does Find & Replace do with trees?
- Its three tree scopes (Designer Pages, Visual Designs, Shared Components) and their writers: `tree-search-find-replace.md`.

## Tests?
- `tests/tree_search_test.php`: texts, replace keeps wiring, placed ids, plain text with components, matching components and their SQL, LIKE safety, source pins (the widget's too); the pieces of a text. The design writer: `tree-search-find-replace.md`.
