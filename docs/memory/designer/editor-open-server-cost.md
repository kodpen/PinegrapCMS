---
name: editor-open-server-cost
description: What the server does when edit_system_style.php opens a design, measured on a sandbox (PR #17300): the per-page loop, the one decode of each tree, the queries and the response size left
module: page_base_version
---

## How was the open measured?
- Sandbox (`tools/setup_sandbox.sh`, Turkish panel), style 714 made a visual design with its 32 pages each holding `tests/fixtures/designer/big_page.json` (1,539 nodes, 245 KB), style 715 the same with one page. `curl` of `edit_system_style.php?id=…` signed in as admin, median of 12; queries logged by a local, uncommitted line in `pg_db_run()`.
- Before PR #17300: 1 page 0.17 s, 264 queries in all for 32 pages, 0.55 s, 9.3 MB of HTML. SQL was about 70 ms of it; the rest is PHP.
- Timeline of a one-page open: 48 ms to `pg_designer_screen_render()` (init, session, the record and door checks), 65 ms building `sdDesign`, 46 ms printing the rest.

## What did PR #17300 change?
- Each page's tree was decoded twice: `pg_designer_tree_decode()` for the editor and `pg_page_base_hash()` for the `baseHash` Save sends back, which decoded the stored JSON again, walked it to drop note props and encoded it. That hash was about 5 ms of the 8 ms a 245 KB page cost.
- Now `pg_designer_screen_page_tree()` (`includes/designer_screen.php`) decodes once and hashes that array with `pg_page_base_hash_decoded()`; the notes walk runs only when the JSON text can hold a note key (`pg_page_base_may_hold_notes()`). The hash and the tree are the same as before (`tests/page_base_version_test.php`).
- Measured: 32 pages 0.55 s → 0.42 s; one page unchanged. Nothing on the screen changes.

## What cost is left, largest first?
- Response size: every page's whole tree goes into `sdDesign.pages` on open (9.3 MB for 32 big pages). Sending only the open tab's tree would change how `style_designer.src.js` switches tabs.
- `sdDesign.i18n`: on a site not in English, 14,750 `_sdT()` keys and 1.25 MB on every open (`pg_designer_i18n_map()`, 16 ms to build, 3 ms to encode). A separate script the browser keeps would take it off each open.
- Per-page queries, one row each: `pg_cf_load_page_form_settings()` (`custom_form_pages`), `pg_of_page_group()` (`order_form_pages`) and `pg_page_bundle_hold()` (from `pg_experiment_editor_config()`). Three per page; one `IN (…)` query each would do. (confirmed 2, 2026-12-25)
- `pg_page_draft_folder_id()` (`includes/fn/designer.php`) keeps only an id above 0: on a site with no drafts folder it queries `config` for every call, two per page on open (64 of the 264 queries). (confirmed 2, 2026-12-25)

Related: designer/designer-performance.md, designer/multi-page-designer-editor.md, platform/performance-monitor-cost.md
