---
name: background-render
description: pg_background_render(): the one in-process page render of the passes that draw many pages; what it catches, restores and lends; which pages each pass covers and as whom (audit_run.php)
module: background_render
---

## What is the background renderer?
- `pg_background_render($render, $get)` in `includes/fn/background_render.php`, loaded by the passes, not by `functions.php`. `$render` is a callable returning the page's HTML; `$get` the address values the render reads (`page`, a widget's `r`/`id`/`form_id`).
- `pg_seo_render_page()` (`seo_structure.php`) keeps the type check and `pg_seo_render_context()` and renders through it; the structure pass and the accessibility pass (`pg_a11y_check_page()`) both go through `pg_seo_render_page()`. The search index keeps its own `pg_search_index_render()` (`includes/fn/site_search.php`, #4733): the same `catch (Throwable)`, buffer level and `$_GET` restore under `pg_error_throws(true)`, without the lent token, the catalog reset or the rendering flag, which its pages do not need.

## What does it catch and restore?
- `catch (Throwable)`: an `Exception` from `output_error()` and an `Error` (a call on null, an undefined constant on PHP 8) both come back as `error`; an `Error` message carries its class, file and line. Before, only `Exception` was caught: one page with an `Error` ended the pass, and the structure queue and the accessibility cursor never got past it.
- Output buffers above the caller's level are discarded, so a render that threw half way does not swallow the next page's output or the process's own.
- Lent and put back in `finally`: the `$_GET` keys (removed if they were absent), the session token (an empty placeholder unset afterwards, never left blank: `validate_token_field()` rejects an empty token), the `pg_seo_rendering()` flag (its previous value, not off). The catalog item resolver is reset before each render.
- An `exit()` inside the render still ends the process; that is not catchable.

## Which pages does each pass render, and as whom?
- One place: `pg_render_pass_scope('index'|'structure'|'a11y')` and `pg_render_pass_covers()` (pure) in the same file. Index: its type list (calendar view with calendars, catalog, express order, order form, cart with e-commerce), private folders kept (search filters rows by folder), the page's search switch on. Structure and accessibility: `pg_seo_renderable_page_types()`, public folders only. No pass renders an archived folder (#4771).
- The structure pass forgets the findings of a page it no longer covers (made private, folder archived) like an unrenderable one; before, it scored private pages too.
- That forgetting (`pg_seo_forget_findings()`, statements from the pure `pg_seo_forget_findings_sql()`) leaves the `a11y_` rows: the accessibility pass owns them and the editor's measured ones wait for the next save. Before #13847 a page the structure pass could not render (no event, no record, empty page) lost its accessibility findings too.
- A catalog detail page is rendered with the first enabled product of the groups of every catalog page pointing at it, subgroups included (`pg_seo_catalog_group_subtree()`, pure; group 0 is the top). Before #13847 only the first catalog page's own group was read, so a shop whose products sit in subgroups, or a catalog with no group picked, never had its detail page checked.
- Always as a visitor who is not signed in. The jobs have no session; a web run of `seo_analyze_job.php` or `job.php` is anonymous too (`platform/job-web-run-anonymous.md`).
- The buttons (Analyze HTML Structure, Check Pages Now) go to `audit_run.php`, which defines `PG_ANONYMOUS_RENDER` before `init.php` (`pg_auth_anonymous_run()`: no session or remember-me user, like `UPDATE_SEARCH_INDEX`), checks the caller's role from the session, closes the session and empties `$_SESSION` for the tick, then reopens it for the notice. Before, the buttons rendered as the signed-in manager, so a gated page's findings depended on who pressed.

Tests: `tests/background_render_test.php`, `tests/render_pass_scope_test.php`.
