---
name: js-bundles
description: Scripts minified from a list (pg_js_bundles(), tools/build_js.php): the bundles, how a screen prints one, src mode, the CI check, the test, the Workspace drawer's loader on record screens.
---

## Which scripts are built, and from what?
- `pg_js_bundles()` (`asset-list-files.md`) maps each `.min.js` under `assets/js/` to its sources in run order. `workspace.min.js` joins the scripts of every Workspace screen (`workspace_editor.js` first, `workspace.js` last); `workspace_palette`, `_board_channel`, `_tour`, `_guest` and `_side` are one-to-one.
- `workspace_side.min.js` (the Workspace list of the main menu) is loaded by `output_menu()` on every panel page of the team, so it stays small and apart from `workspace.min.js` (`tests/js_bundles_test.php`).
- `backend.min.js` is built from `backend.src.js` and the small scripts every panel screen runs, the search window and the panel's search box among them (every panel screen; #2054: 502 to 219 KB); `output_header()` prints it with `pg_js_bundle_tags(..., false)`, not deferred, because the screens' inline scripts call it as they run.
- `chat_backend.min.js` from `chat_backend.src.js` (the chat page, #12558).
- `style_designer.min.js` is built from `style_designer.src.js` and its block family files (`pg_designer_js_sources()`, `designer/designer-block-family-files.md`) (the visual designer, #3063: 4.7 to 2.0 MB), printed the same way by `includes/designer_screen.php`; its parts not needed to open a page are bundles of their own, run on first use (`pg_designer_parts()`, `designer/designer-parts-on-demand.md`); the installer's starter step loads its one URL.
- The PHP that reads the designer's code (`pg_designer_i18n_keys()`, the block styles), `check_lang.php`, `check_bindings.php` and the tests read the source, which ships with the product; `clean_up.php` lists the old `style_designer.js`. The Workspace sources carry no `.src` in their names.
- A PR commits the sources, never a `.min.js` (`tools/check_pr.php` refuses it): the landing builds every bundle (`workflow/merge-train-tool.md`), and CI and `git push` build a PR's bundles before its tests. To try a change in a sandbox run `php tools/build_js.php` (Node with `npx`), then `git checkout` the `.min.js` files before committing.
- terser is pinned in the tool (`TERSER`) so every machine writes the same bytes; change it only together with a rebuild of every bundle. On a train and on `development` CI runs `--check` (line endings do not count).

## How does a screen load a bundle?
- Never by a source name: `pg_js_bundle_tags('assets/js/workspace.min.js')` (`<script defer>` tags) or `pg_js_bundle_urls()`; each URL carries the file's mtime as `?v=`.
- `pg_js_bundle_stamp($bundle)` joins those `?v=` numbers (`pg_js_urls_stamp()`); `pg_js_stamp_stale()` tells a page drawn with another one. The settings dialog sends its page's (`ui/settings-pane-stale-page.md`).
- `pg_js_bundle_files()` answers with the `.min.js` when the site runs minified (`ENVIRONMENT_SUFFIX` `min`), with the sources one by one in `src` mode, and with the sources too when the `.min.js` is missing.

## What does the test check?
- `tests/js_bundles_test.php`: every bundle and source exists, a source sits in one bundle only (a screen loading both would run it twice), every `assets/js/workspace*.js` is in a bundle (one written into its own `<script>` would be served unminified and drift), `workspace.js` runs last. A new Workspace script: add it to a bundle, or add a bundle to the list, and run the tool.

## Why is there no workspace.js when a record screen opens?
- Record screens with a Workspace button (`ws_record_button()`: order, product, contact, invoice, receipt, waybill, ERP account, calendar event, submitted form, incoming e-invoice) print `ws_record_loader()` (`includes/workspace/screen.php`) instead: the first click on a `[data-ws-record]` button fetches the bundle's files in order, then opens that record's drawer (`window.PGWsPendingRecord`). Code on those screens cannot assume `workspace.js` is there at page open.

Related: docs/memory/core/important-files-and-js-twins.md
