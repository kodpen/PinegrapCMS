---
name: bug-hunt-areas-widgets-region-starters
description: Bug hunt of the server's starter trees for region widgets (2026-12-08, #14586): pg_ltd_widget_tree() against _buildStarterTree(), ids, texts, Bootstrap 5 classes; read clean, nothing fixed
---

## Which area was it?
- `includes/fn/widgets_region_starters.php`: `pg_ltd_widget_tree($kind)`, the starter layout the bulk move to the visual designer gives a widget it makes from a classic region node (menu, menu sequence, ad, tag cloud, login, cart link, comments block). Its twin is the `menu_region`, `menu_sequence_region`, `ad_region`, `tag_cloud_region`, `login_region`, `cart_link` and `comments` cases of `_buildStarterTree()` in `assets/js/style_designer.src.js`.
- The caller is `pg_ltd_widget_row()` in `legacy_to_designer_run.php` (`designer/legacy-page-parts.md`).
- PR #14586.

## What was fixed?
- Nothing. No fault a user meets was found.

## What was read and found clean?
- Twin match: each of the six own trees was compared node for node with the JS case (tags, classes, custom names, `_attrs`, `_bindings`, `_bindParams`, the trailing empty `loop_area` of menu sequence, login and cart link). `comments` uses `pg_comments_default_tree()`, which `tests/comments_widget_test.php` compares.
- Ids: node `_id`s are `sd_1`… per tree, the same form as the editor's `gid()`; the editor raises its counter over them on load. All seven trees have unique `_id`s.
- Element ids: the navbar collapse (`menu_xxxxx`) and the carousel (`ads_xxxxx`) get a five-character random suffix per call, and the toggler's `data-bs-target` / `aria-controls` and the carousel controls name the same id. One widget placed twice on a page is told apart by the renderers (`pg_sw_uniquify_row_ids()` in `widgets_menu.php`, `widgets_ad_region.php`, `widgets_account.php`, `widgets_comments.php`).
- Texts: every `lang()` key resolves in Turkish (`check_lang.php`); `Weight {var}` is filled after translation, as `_sdT('Weight {var}', n)` does.
- Site output: only Bootstrap 5.3 classes (`column-gap-3`, `row-gap-1`, `link-body-emphasis`, `text-bg-danger`, `object-fit-cover`, `navbar-expand-lg`, carousel classes).
- An unknown kind returns `null`; `pg_designer_tree_encode()` then gives `''` and `pg_ltd_widget_row()` returns `null`, so the run writes a "could not be saved" line instead of an empty widget.
- A region already made a widget in the same run is found by `pg_ltd_widget_row()` (same settings and name since the run started), so no second row is written.

## What is left?
- Nothing from this file. The JS twin was read only (open PRs hold `style_designer.src.js`); no fault was found there either.

Related: docs/memory/designer/legacy-page-parts.md, docs/memory/workflow/bug-hunt.md
