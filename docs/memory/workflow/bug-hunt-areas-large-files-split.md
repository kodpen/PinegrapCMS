---
name: bug-hunt-areas-large-files-split
description: Bug hunt of the large-file seams LF3-LF5 (#12675, #12717, #12761, 2026-12-03): one fault fixed (a configured backend.src.css address), what was compared and read clean
module: asset_lists
---

## Which area was read?
- The seams of plan large-files-no-growth: the bundle lists out of `output.php` (LF3, #12675), `backend.min.css` from several sources (LF4, #12717), `style_designer.min.css` from its list (LF5, #12761): `includes/fn/asset_lists.php`, `includes/asset_lists/`, `includes/designer_screen.php`, `pg_designer_part_urls()`, `_sdPartScript()`, `tools/build_css.php`, `tools/css_minify.php`, `tools/look_rules.php`, `tools/merge_train.php`, `tools/pre_push.sh`.

## What did it fix?
- `CONTROL_PANEL_STYLESHEET_URL` naming `assets/css/backend.src.css` loaded that source alone, so the rules of every later source were gone from the panel (the System Status gauge's flow today). It is now followed by the other sources (`core/panel-stylesheet-sources.md`).

## What was compared and found clean?
- `pg_js_bundles()` and `pg_css_bundles()` against the functions of `output.php` just before LF3, as data: every bundle's sources and order equal; only `pg_health_flow` and `pg_install` added since, by their own PRs.
- `build_css.php --check` and `build_js.php --check` on `development`: every bundle current. The minifier changes only whitespace and comments, so the one-source `style_designer.min.css` holds every rule of `style_designer.css`.
- The screens that print a stylesheet (panel head, Workspace home, dashboard, Visitors, image editor, designer) all go through `pg_css_bundle_files()`; no file links `backend.src.css` or `style_designer.css` by hand. A designer part's `.css` address is added as a `<link>` before its scripts.
- The sandbox runs `ENVIRONMENT=development`, so a screen check sees the sources, not a stale `.min.css`.

## What was left as it is?
- Every request builds the stylesheet map through `init.php` (about 0.7 ms, part files included): not changed.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/workflow/large-files-proposal.md, docs/memory/core/asset-list-files.md
