---
name: asset-list-files
description: The list files of the minified scripts and stylesheets (includes/asset_lists/): the format, adding a source or a bundle, what stays in code, how the move out of output.php was proved
module: asset_lists
---

## Where is a bundle's list?
- One file a bundle: `includes/asset_lists/js/<name>.txt` is `assets/js/<name>.min.js`; `includes/asset_lists/css/<name>.txt` is `assets/css/<name>.min.css`. Names in lower case, digits and `_`.
- Read once per request, files in name order, by `pg_asset_lists()` (`includes/fn/asset_lists.php`); `pg_js_bundles()` and `pg_css_bundles()` build their maps from it. `includes/` is closed to the web (`deny from all`), so the `.txt` files are not served.

## What is in a list file?
- One source a line, a path under the software directory, in run order. Blank lines and lines starting with `#` are left out, spaces around a path too (`pg_asset_list_parse()`).
- The first comment line names the bundle, the next ones say why the order is what it is (what used to be the comment above its row in `output.php`).
- A stylesheet list names its sources in cascade order; only `backend.txt` and `style_designer.txt` may hold several, the others one (their screens print one address; `css-bundles.md`).

## How is a script or a bundle added?
- A new script joins its bundle with one line in that bundle's file; a new bundle is a new file. `includes/fn/output.php` is not edited for either (`workflow/large-files-proposal.md`).
- Not listed: `style_designer.min.js` (`pg_google_fonts.js` plus `pg_designer_js_sources()`) and the designer part bundles (`pg_designer_part_files()`) are worked out in `pg_js_bundles()`; a script list file named `style_designer*` is refused by `tests/asset_lists_test.php`. The designer's stylesheet has a list (`css/style_designer.txt`, LF5, `designer-stylesheet-sources.md`); a part's stylesheet comes from its part file.
- A test checks a bundle through `pg_js_bundles()` / `pg_css_bundles()`, never by reading a PHP or list file's text.

## How was the move proved?
- The lists moved out of `output.php` in #12675 with every bundle's sources and order unchanged (compared as data before and after), and `build_js.php --check` and `build_css.php --check` built the same bytes. Only the order of the map's keys changed (list files by name, then the designer's), which no reader uses.

Related: docs/memory/core/js-bundles.md, docs/memory/core/css-bundles.md, docs/memory/workflow/large-files-proposal.md
