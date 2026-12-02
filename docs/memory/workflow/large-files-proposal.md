---
name: large-files-proposal
description: The no-growth arrangement for the very large files: the files listed, the 50-line warning figure, where a new feature goes instead, the seams LF3 to LF5 built
---

## Why was it set up?
- The owner asked (2026-11-30) whether to slow new features and split the large files. The architect: no slow-down; a file is split where PRs meet in it, when touched; the designer core (one closure, 325 tests read it) after the launch (`after-launch-roadmap.md`). Owner (2026-11-30): "Önerilerine katılıyorum."

## Which files are listed?
- A file is listed when it is over 8,000 lines and was held by two or more open PRs at once (median) in the census month (`large-files-census.md`):
- `assets/js/style_designer.src.js`, `assets/css/backend.src.css`, `assets/css/style_designer.css`, `assets/js/workspace.js`, `includes/fn/output.php`, `assets/js/pg_image_editor_model.js`.
- Not listed (median 1 at once): `backend.src.js`, `ecommerce.php`, `view_folders.php`, `product_builder.php`, the open version's migration file; `pg_office_view.js`, `workspace_flow.js`, `image_editor.php` grow under one plan each.

## Which figure does the warning use?
- A PR that makes a listed file longer by more than 50 lines (added minus removed) gets the warning; one figure for every file. In `tools/check_pr.php` since LF2 (`large-file-growth-check.md`).
- Over 50 in November: 171 of 360 designer PRs, 112 of 406 on `backend.src.css`, 65 of 232 on `workspace.js`, 9 of 258 on `output.php`. Plan steps were 316 of the 357; a PR outside a plan was over 50 in 41 of its 272.
- A warning, never a refusal: a fix stays where its fault is (plan "What must it never do?"). The PR body says why the file grew.

## Where does a new feature go instead?
- Image editor: a `pg_image_editor_<feature>.js` in its bundle; the model gets the call.
- Designer: a part (`includes/designer_parts/<name>.php`, loaded on first use) or a block family file; the core gets the stub that calls it (`designer/designer-parts-on-demand.md`).
- Workspace: a `workspace_<feature>.js` setting a `window.PGWs*` hook; `workspace.js` gets the call.
- Panel stylesheet: an `assets/css/backend_<topic>.src.css` and one line in `includes/asset_lists/css/backend.txt` (LF4, `core/css-bundles.md`).
- Designer stylesheet: an `assets/css/style_designer_<topic>.css` and one line in `includes/asset_lists/css/style_designer.txt`; a rule only one designer part uses goes in that part's `styles` (LF5, `core/designer-stylesheet-sources.md`).
- PHP: an `includes/fn/<module>.php` (`CLAUDE.md`, Fixed rules 4); `output.php` gets the call.

## Which seams were built?
- LF3: the bundle lists out of `output.php`, one file per bundle (`core/asset-list-files.md`). The module may not be named `bundles.php` (product bundles).
- LF4: `backend.min.css` from the sources `css/backend.txt` lists, `src` mode one `<link>` a source, the reader `pg_css_bundle_text()` (`core/panel-stylesheet-sources.md`).
- LF5: `style_designer.min.css` from the sources `css/style_designer.txt` lists, and a designer part's `styles` loaded with it (`core/designer-stylesheet-sources.md`). Proof: the joined sources are `style_designer.css` byte for byte, the other `.min.css` unchanged, Chromium parses the same rules.
- Architect (2026-12-01): the main menu rows of `output_menu()` (59 PRs, 1,575 lines) from a list is not a seam step now; it is looked at again when the menu is next changed by a plan.
- No seam step for the designer core (its seams exist; its split waits for the launch) or for `workspace.js` (its seam exists; only its list moves in LF3).

## How is it proved equal?
- A moved function or rule block is the same text; a stylesheet split builds the same bundle; the tests of the bundle lists (`tests/js_bundles_test.php`, `tests/css_minify_test.php`) pass unchanged.

Related: docs/memory/workflow/large-files-census.md, docs/memory/workflow/large-file-growth-check.md, docs/memory/workflow/after-launch-roadmap.md, docs/memory/core/js-bundles.md, docs/memory/core/css-bundles.md
