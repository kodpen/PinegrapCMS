---
name: large-files-census
description: Census of the largest source files over November 2026 (style_designer.src.js, backend.src.css, style_designer.css, workspace.js, output.php): pull requests, growth, open at once, seams, readers
---

## How was it measured?
- `development`, 2026-11-01 to 11-30: 5,071 merged PRs (first-parent merges). Per file: the PRs that changed it, lines added and removed, PRs open at the same time (from a branch's first commit to its merge), where in the file the hunks were.
- Kind by title: `[plan:…]` a plan step (new feature), the rest `[iş]` tasks, fixes among them.

## What entered each file?
- `assets/js/style_designer.src.js` (101,387 lines): 360 PRs, +32,624 / -7,678 (net +24,946); 294 plan steps, 66 others; median 3 open at once, at most 14.
- `assets/css/backend.src.css` (40,282): 406 PRs, net +18,679; 298 plan steps; median 2 open at once, at most 10. Every new panel screen's rules land here.
- `assets/js/workspace.js` (35,081): 232 PRs, net +10,451; 181 plan steps; median 2, at most 7. Its features already sit in about 50 `workspace_*.js` files; it holds the screens and 47 `window.PGWs*` joins.
- `assets/css/style_designer.css` (10,432): 142 PRs, net +4,065; 130 plan steps; median 4 open at once, at most 10: the most crowded file per line.
- `includes/fn/output.php` (8,652): 258 PRs but only net +1,670 (median +2 lines a PR). Hunks: `pg_js_bundles()` in 133 PRs, `output_menu()` 59, `pg_designer_parts()` 29 (before #11615), headers 36.
- In `pg_js_bundles()` the hot lines are lists: the image editor bundle is one long line of sources rewritten by each step that adds one (about 40 PRs), `pg_dash.min.js` the same (13), and the Workspace list.
- In `output_menu()` (1,575 lines) a new screen's row is a `$menu_items[n]` line added by hand.

## How much does a pull request add?
- Net lines a PR added to the file, median / 90th percentile: designer source 46 / 205, `backend.src.css` 23 / 120, `workspace.js` 22 / 124, `output.php` 2 / 20.
- Fixes and other non-plan PRs, 90th percentile: designer 62, `backend.src.css` 59, `workspace.js` 110 (screen fixes that redraw a part), `output.php` 34.

## Which seam does each have?
- Designer source: two. Block family files `style_designer_blocks_*.js` (glob, #8022) join `style_designer.min.js`; parts `includes/designer_parts/<name>.php` (#11615) are bundles of their own loaded on first use (`designer/designer-parts-on-demand.md`).
- `workspace.js`: a `workspace_<feature>.js` that sets a `window.PGWs*` hook, listed in `pg_js_bundles()` (`core/js-bundles.md`).
- `backend.src.css`: none. `pg_css_bundles()` maps one `.min.css` to one source and `pg_default_control_panel_stylesheet_url()` prints one URL in `src` mode.
- `style_designer.css`: none. `includes/designer_screen.php` prints it as written; a designer part carries no stylesheet.
- `output.php`: the bundle lists are code in the file; the main menu rows are code in `output_menu()`.

## What reads them by name?
- Tests (`tests/*_test.php`): designer source 324 files, `backend.src.css` 145 (121 `file_get_contents()` of the path), `workspace.js` 163, `output.php` 79, `style_designer.css` 26.
- Tools: designer source 9 (`check_lang`, `check_bindings`, `check_audit_rules`, `check_canvas_samples`, `pre_push.sh`, the `bs6_*` switch tools); `backend.src.css` 8 (`check_bs6`, `look_rules`, `check_look_baseline.json`, `bs6_*`); `output.php` 10 (`build_js`, `build_css`).
- PHP: `pg_designer_js_all_sources()` reads the designer's core, families and parts; a stylesheet has no such reader.

## What stayed quiet?
- Median 1 open at once: `backend.src.js` (16,718 lines, 106 PRs), `ecommerce.php` 97, `view_folders.php` 54, `product_builder.php` 43.
- Grown fast by one active plan, not by many: `pg_image_editor_model.js` +13,863 and `includes/fn/image_editor.php` +6,789 (image editor), `pg_office_view.js` +9,806, `workspace_flow.js` +7,035.

Related: docs/memory/workflow/large-files-proposal.md, docs/memory/workflow/held-file-bundled-sources.md, docs/memory/core/js-bundles.md, docs/memory/core/css-bundles.md
