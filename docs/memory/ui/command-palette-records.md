---
name: command-palette-records
description: Panel search box (Ctrl+K) record results: which records a viewer gets, the Turkish match of each type, the result picture's address, what a failed request shows
---

## Which records may a result show?
- Those whose edit screen opens for the viewer (the panel's own kinds: `command-palette-own-kinds.md`): the ten kinds shared with the Workspace's search append `ws_record_search_scope()` (`workspace/workspace-record-kind-search.md`; its rules are `pg_panel_search_scope_sql()`, `fn/auth.php`), so the cap and Load More count only those.
- Role 3: pages, form pages, files in their edit folders; contacts of their groups. Roles 1-2: users of lower roles; role 3 none. No grant: `(0 = 1)`. Files drop design files below designers and ERP-kept documents.
- Each type's text condition is `pg_panel_search_match_sql()` (`includes/panel/search.php`; the columns come from `ws_record_kinds()` and `ws_panel_record_kinds()`): `pg_list_search_where()` with the query as one word, values written in escaped, so on a Turkish panel I, İ, ı and i are one letter as in the panel lists ("yildiz" finds "Yıldız"; under utf8mb4_unicode_ci ı never equals i) (PR #17100, `tests/panel_search_turkish_where_test.php`).
- Each result carries its `url`, made on the server (`pg_panel_search_address()`); `pg_panel_search.js` keeps only the icons (`RESULT_ICONS`).
- A result's picture is a whole address, `pg_panel_search_picture()`: a file name after `PATH`, else a contact's `contacts.image` through `pg_contact_image_address()` (an Unsplash pick as it is). The box sets it as it is, no path before it (PR #17100); one that does not load gives way to the icon.
- Binned pages, forms and files are left out (`pg_designer_not_binned_sql()`); before, they came as `pgbin_<id>_<name>` (#4419, PR #4495). Pinned by `tests/panel_search_access_test.php`.

## What does the box show when a request fails?
- `window.pgPanelSearchFailText(resp, …)`, called by the window: the server's `message` (an ended session says how to sign in again), else "An error occurred.", also for an HTML page or a `null` answer.
- The same words sent again are asked again. Pinned by `tests/panel_search_failure_test.php` and `tests/panel_search_box_test.php`.

Related: docs/memory/ui/command-palette.md, docs/memory/ui/command-palette-ranking.md
