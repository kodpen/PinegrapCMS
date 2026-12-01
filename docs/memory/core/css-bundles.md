---
name: css-bundles
description: The panel stylesheet served minified from one or more sources (pg_css_bundles(), tools/build_css.php, tools/css_minify.php): what the minifier keeps, src mode, private label, how it was proved equal
---

## Which stylesheet is minified, and from what?
- `pg_css_bundles()` (`includes/fn/asset_lists.php`) maps each `.min.css` under `assets/css/` to its sources in order, from one list file a stylesheet, `includes/asset_lists/css/<name>.txt` (`asset-list-files.md`), as `pg_js_bundles()` does for scripts. `backend.min.css` from `backend.src.css` (#2054: 596 KB to 386 KB, 132 to 64 KB gzipped).
- `style_designer.min.css` from `style_designer.txt` (LF5), and `style_designer_<part>.min.css` from a designer part's `styles`: `designer-stylesheet-sources.md`.
- Only `backend.txt` (LF4) and `style_designer.txt` (LF5) may name several sources. The other stylesheets' screens print one address (`pg_image_editor_style_url()`, `pg_visitors_style_url()`, `pg_dashboard_v2_style_url()`), so `tests/asset_lists_test.php` keeps them at one source.
- The build joins the sources in order (`pg_css_bundle_join()`: a line break after a source that has none) and minifies the joined text once, so a cut at a line between two top-level blocks builds the same bytes.

## How does a page load it?
- `pg_css_bundle_files($bundle)` answers with the `.min.css` when the site runs minified (`ENVIRONMENT_SUFFIX` `min`) and the file is there, else with the sources one by one, so `src` mode and an update that left the copy out still work. `pg_css_bundle_urls()` / `pg_css_bundle_tags()` add `?v=` mtimes.
- The panel head prints `pg_control_panel_stylesheet_tags()`: one `<link>` per address of `pg_default_control_panel_stylesheet_urls()` while `CONTROL_PANEL_STYLESHEET_URL` is the default, else only the private-label address (`pg_control_panel_stylesheet_urls()`).
- `pg_default_control_panel_stylesheet_url()` is the first default address; `init.php` defines the constant from it and the private label settings compare against it, so a saved default still reads as "no private stylesheet".
- System Status' cache clear touches `backend.min.css` and every source of it.
- A PR commits the sources, never the `.min.css` (`tools/check_pr.php` refuses it): the landing runs `php tools/build_css.php` (PHP only), and CI and `git push` build it before a PR's tests; `--check` runs on a train and on `development`.

## What does the minifier take out, and what does it keep?
- `pg_css_minify()` (`tools/css_minify.php`, `tests/css_minify_test.php`): comments go; a whitespace run becomes one space; the space beside `{`, `}` and `;` goes. Quoted strings, escapes and an escape's closing space stay. Nothing is reordered or merged.
- A comma keeps its space: a custom property holds its value as written (`var(--x, 1px)`), and scripts may read that text with `getPropertyValue()`.

## How was it shown to be the same stylesheet?
- LF5: the list's joined text is `style_designer.css` byte for byte (sha256 `70466325…`), the other five `.min.css` kept their sha256, Chromium parsed 898 top-level rules of `style_designer.css` and of the new `style_designer.min.css` with equal `cssText`, and a trial cut into two listed sources at line 8845 built the same bytes.
- LF4: the build from the list wrote `backend.min.css` with the same sha256 as before (`0b984ed6…`), and a trial cut of `backend.src.css` into two listed sources at a top-level line built the same bytes too.
- In Chromium both files were parsed as `<style>` and every rule's `cssText` compared: equal once whitespace runs are folded (a line break inside a custom property value becomes a space, the same whitespace token). Computed styles of whole panel screens were too noisy to compare (live clock, content loaded after the page).

Related: docs/memory/core/js-bundles.md, docs/memory/core/panel-stylesheet-sources.md, docs/memory/core/designer-stylesheet-sources.md
