---
name: panel-stylesheet-sources
description: A new panel CSS rule in a backend_<topic>.src.css of its own and its list line (LF4), what each source must hold, the reader pg_css_bundle_text() tests use
module: asset_lists
---

## How does a new panel rule get a source of its own?
- A new `assets/css/backend_<topic>.src.css` with the Pinegrap comment header, then one line in `includes/asset_lists/css/backend.txt`, at the place in the cascade it needs (usually last). `backend.src.css` stays first: it holds `@charset` and the token block.
- Each source is whole: it opens its own `@layer custom { … }` and closes every block it opens, because in `src` mode each is its own `<link>` (`tests/asset_lists_test.php` counts the braces).
- `tools/look_rules.php` reads the list file, so `check_look.php` counts the new file under its own path. The PR adds its entry to `tools/check_look_baseline.json` after `backend.src.css`, `size`, `weight` and `colour` at 0: `tests/check_look_test.php` wants one for every stylesheet.

## How does a test or a tool read the panel's rules?
- `pg_css_bundle_text('assets/css/backend.min.css')`: the sources joined as the build joins them, so a rule is found wherever its source file is. A test never reads `backend.src.css` by path (LF4 moved about 150 tests to it); a test of several sheets maps the bundle name to the reader (`isset(pg_css_bundles()[$sheet])`).
- The Flows canvas harness gets the list from `pg_css_bundles()` (`tests/js/flows_canvas_server.php`) and links each source, or `backend.min.css` with `--min`.

## What does a configured panel stylesheet address load?
- A private-label address (`CONTROL_PANEL_STYLESHEET_URL`) loads alone. One whose path is the first source's (`/pinegrap/assets/css/backend.src.css`: the example in `data/config(default).php`, or a src-mode default saved with an older `?v=`) is followed by the other sources (`pg_control_panel_stylesheet_urls()`). Before the bug-hunt PR it loaded alone and the panel lost every later source's rules.

Related: docs/memory/core/css-bundles.md, docs/memory/core/asset-list-files.md, docs/memory/workflow/large-file-growth-check.md
