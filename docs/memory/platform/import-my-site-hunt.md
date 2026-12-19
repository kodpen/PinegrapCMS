---
name: import-my-site-hunt
description: Bug hunt of Import My Site (import_design.php), 2026-12-19: three faults fixed (page names, disk room, failed saves), what read clean, what was left
---

## What was looked at?
- `import_design.php` whole: the gates, the form, `scan()` and its crawl, the fetch walk, the import loop and its summary; `url_to_absolute.php` through `resolve_url_for_scan()`. Import ZIP File and `update_imported_items.php` were hunted before (`zip-import-hunt.md`) and not read again. Tests: `tests/import_design_hunt_test.php`.

## What was fixed?
- A page name built from the address kept what the address decoded to: `/menu%3F2.html` gave the page `menu?2`, `%25` a `%`, `%2F` a `/`; a `+` in the address or in the tag stayed too. Such a page saved and never opened at its address (`pg_designer_page_name_error()` refuses the same characters). `import_design_page_name_safe()` makes each of `? % + / \` and control characters a hyphen; an empty name is `home`. The last segment is cut with `pg_basename()`.
- Nothing checked free disk space: up to 2,500 files, each up to the upload limit, could fill the disk the site and its database run on. A file is now skipped with reason `disk` when `pg_explorer_disk_has_room()` says no (64 MB margin), before an old file is backed up; the files after it are skipped without being fetched.
- A failed INSERT of a style, page or file row (a page over `max_allowed_packet`) went through `db()`, which ends the request with "Query failed.": the items before it kept their links to the old site, since `update_imported_items()` never ran.
- The three INSERTs now run with `db_q()`; a failure skips the item with reason `save`, deletes a style left without its page, unlinks a file left without its row and gives a backed-up old file its name back (`import_design_restore_backup()`). See `import-design-summary.md`.
- A page over `max_allowed_packet` also closed the connection, so the next query still ended the import on "Query failed."; it is now reported as too large and the import goes on (#16704, `import-design-packet-reconnect.md`).

## What read clean?
- Gates on the file: `validate_user()` + designer area outside the command line, `pg_hosted()` refused for a direct call too, the command-line mode told by `PHP_SAPI === 'cli'` (not a missing Host header), `validate_token_field()` on scan and import.
- Fetch: http/https only (`import_design_url_is_web()`), every hop checked by `api_http_check_url()` and pinned, at most five redirects, 5 s connect and 30 s total, TLS verified, each answer held to the upload limit (`import-design-fetch.md`).
- Crawl: start host only (www ignored), a seen-list by path and query, root not crawled twice, fragments dropped, 2,500 items and 20 levels at most on the web, link depth 0 or 1 from the form.
- Writes: file names through `prepare_file_name()`, `pg_import_name_fit()` and `get_unique_name()`; blocked types by `pg_upload_name_blocked()`; an old file under a tag backed up, never overwritten; the scan tree and the summary escaped.

## What was left, and why?
- `max_execution_time 0` and `memory_limit -1` also on a web call. The scan streams its tree, so a closed tab ends it; the import does not stream and runs to its end after the browser gives up. A time budget would change what a long import does, so it was left.
- The command-line mode reads `$argv[1..3]` without checking them and imports up to 999,999 items; only a shell user reaches it.
- The `Import My Site` parent folder and the import's own folder are still made with `db()`; a failure there ends the request before any item is written.
