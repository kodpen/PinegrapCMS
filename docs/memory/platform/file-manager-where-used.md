---
name: file-manager-where-used
description: The file manager's "Where used" (explorer_file_usage): the sources it scans by name, what it reads by id, the cap, the answer
---

## What does "Where used" scan?
- `pg_explorer_handle_file_usage()` in `includes/explorer/handle_file_usage.php` (the `explorer_file_usage` case of `pg_explorer_handle()`), on demand (`loadFileUsage()` in `view_folders.php`): no index helps. The file must be in a folder the person sees (`pg_explorer_folder_visible()`); an ERP document is refused before.
- `files.name` is the address, so a LIKE on the name runs over: page regions (`pregion_content`, named by their page), common regions, dynamic regions, pages (tree, meta tags, JSON-LD), styles, shared components (no link: no screen of their own), calendar events, e-mail campaigns (`body`, named by subject); with commerce products and product groups; with ads on ads (content, caption).
- Every text column, and the form, menu, login region, short link and settings texts: `file-manager-where-used-texts.md`.
- Which forms of the name are searched (encoded, a binned file's own name): `file-manager-where-used-names.md`.
- Columns are probed with `SHOW COLUMNS` first, so a missing column or table is skipped. Picture settings (`og_default_image`, `organization_logo`, `app_icon`) are matched whole.
- Pages listing its folder: `document-archive-hunt.md`.
- Gallery photos (all but the cover): `=` on `products_images_xref` / `product_groups_images_xref.file_name`, own groups. Renames rewrite only settings and catalog photos (`ui/site-picture-rename.md`).
- An import's Undo asks them: `import-file-links.md`.

## When does a hit link?
- Every name is listed for anyone who sees the file's folder; `url` is given only when the target screen admits the viewer (`pg_explorer_file_usage_screen_open()`), else `''` and the JS prints plain text. Pages and page regions: `check_edit_access(page_folder)` (asked once per folder). Common and designer regions, classic styles (`edit_custom_style.php`): role <= 1. Dynamic regions: role 0. Products, product groups and their gallery photos: `USER_MANAGE_ECOMMERCE`. Ads: role < 3, or the ad's `ad_region_id` in `get_items_user_can_edit('ad_regions')`. Visual designer styles (`edit_system_style.php`) always link: `pg_designer_access()` admits roles 2-3 at content level.
- Why: each of those screens ended on "Access denied" for Managers or role-3 file users.
- Calendar events: `pg_explorer_usage_event_open()` (Edit Calendar Event's rule). E-mail campaigns: `pg_explorer_usage_campaign_open()` (role < 3, or the e-mail right on one's own campaign). Names outside a role-3 user's folders still show (a disclosure question, not decided).

## Which records are read by file id?
- Forms, comments, contacts: `file-manager-where-used-by-id.md`.

## How does the Workspace count?
- Behind `WORKSPACE_ENABLED`, `bootstrap.php` and `ws_enabled()`, for a member: `ws_file_usage()` reads by id; what it lists, the gates and the names: `workspace/workspace-file-where-used.md`.

## What is the cap and the answer?
- At most 40 per source (`$usage_cap`; the Workspace: 40 messages and 40 tasks); one more found sets `truncated` and the pane says only the first are listed. Settings hits are not capped.
- `{status, request, file, total, truncated, groups: [{label, items: [{name, note, url}]}]}`; `total` is the number of items listed. The JS escapes every value (`esc()`) and draws an item without `url` as plain text.

## Where are the tests?
- `tests/explorer_handle_file_usage_test.php`: the setting hits, the screen check and the source pins that every edit-screen link passes it.
- `tests/file_usage_gallery_and_settings_marks_test.php`: the gallery sources, the exact match and their link rule.
- `tests/file_usage_names_and_sources_test.php`: the binned name, the encoded forms, the event and campaign link rules, the source pins.
- `tests/workspace_upload_refusals_test.php`: the groups, nothing read without a member or a file, and the source check that the Workspace is loaded behind the flag and `ws_enabled()`.
