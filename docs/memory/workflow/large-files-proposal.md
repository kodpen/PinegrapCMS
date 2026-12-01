---
name: large-files-proposal
description: What the large-files census proposes: the files listed for no growth, the 50-line warning figure for tools/check_pr.php, where a new feature goes instead, the seam steps LF3 and on
---

## Which files are proposed for the list?
- A file is listed when it is over 8,000 lines and was held by two or more open PRs at once (median) in the census month (`large-files-census.md`):
- `assets/js/style_designer.src.js`, `assets/css/backend.src.css`, `assets/css/style_designer.css`, `assets/js/workspace.js`, `includes/fn/output.php`, `assets/js/pg_image_editor_model.js`.
- Not listed: `backend.src.js`, `ecommerce.php`, `view_folders.php`, `product_builder.php` (median 1 at once). Nor the open version's migration file (append-only, closed with its version). `pg_office_view.js`, `workspace_flow.js`, `image_editor.php` grow under one plan each; the census runs again when one is held by two at once.

## Which figure does the warning use?
- A PR that makes a listed file longer by more than 50 lines (added minus removed) gets the warning; one figure for every file. In `tools/check_pr.php` since LF2 (`large-file-growth-check.md`).
- Over 50 in November: 171 of 360 designer PRs, 112 of 406 on `backend.src.css`, 65 of 232 on `workspace.js`, 9 of 258 on `output.php`. Plan steps were 316 of the 357; a PR outside a plan was over 50 in 41 of its 272.
- A warning, never a refusal: a fix stays where its fault is (plan "What must it never do?"). The PR body says why the file grew.

## Where does a new feature go instead?
- Image editor: a `pg_image_editor_<feature>.js` in its bundle; the model gets the call.
- Designer: a part (`includes/designer_parts/<name>.php`, loaded on first use) or a block family file; the core gets the stub that calls it (`designer/designer-parts-on-demand.md`).
- Workspace: a `workspace_<feature>.js` setting a `window.PGWs*` hook; `workspace.js` gets the call.
- Panel stylesheet: an `assets/css/backend_<topic>.src.css` and one line in `includes/asset_lists/css/backend.txt` (LF4, `core/css-bundles.md`).
- Designer stylesheet: a file of its own once LF5 gives it sources; until then the rules go where they are and the warning is expected.
- PHP: an `includes/fn/<module>.php` (`CLAUDE.md`, Fixed rules 4); `output.php` gets the call.

## Which seam steps are proposed?
- LF3 (S) the bundle lists out of `output.php`: `pg_js_bundles()` and `pg_css_bundles()` read one file per bundle, one source per line, as `pg_designer_part_files()` reads parts. The image editor and `pg_dash` lines become one source per line. Proof: `build_js.php --check` and `build_css.php --check` build the same bytes. The module may not be named `bundles.php` (product bundles).
- LF4 (M) `backend.src.css` from several sources in order: the `.min.css` built from a list as the scripts are; `src` mode prints one `<link>` per source; a reader of the joined text for tests and tools, and the 145 tests reading the path moved to it. `private_label.php` compares against the stylesheet URL and must keep working. Proof: the first build equals today's `backend.min.css` byte for byte, before any rule moves.
- LF5 (S) after LF4: `style_designer.css` the same way, and a designer part may name a stylesheet loaded with it.
- Later, the architect's call: the main menu rows of `output_menu()` (59 PRs, 1,575 lines) from a list of rows instead of code.
- No seam step for the designer core (its seams exist; its split waits for the launch) or for `workspace.js` (its seam exists; only its list moves in LF3).

## How is it proved equal?
- A moved function or rule block is the same text; a stylesheet split builds the same bundle; the tests of the bundle lists (`tests/js_bundles_test.php`, `tests/css_minify_test.php`) pass unchanged.

Related: docs/memory/workflow/large-files-census.md, docs/memory/plans/large-files-no-growth.md, docs/memory/core/js-bundles.md, docs/memory/core/css-bundles.md
