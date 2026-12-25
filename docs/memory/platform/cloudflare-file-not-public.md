---
name: cloudflare-file-not-public
description: When a file stops being public, its addresses are cleared from the connected Cloudflare cache: when, which addresses, the limit, what the screen says, which writers call it
module: cloudflare_files
---

## What is the rule?
- When a file stops being public, its addresses are cleared from the connected Cloudflare cache.
- It counts when a public file, its folder or a folder above it is moved, gets another access control, goes to the Recycle Bin or is deleted, and the file is then not public. From private to public clears nothing.

## How does a new writer take part?
- Call `pg_cloudflare_note_files($file_ids, $folder_ids)` (`includes/fn/cloudflare_files.php`) before the write that deletes a file, sets its `folder` or `attachment`, or sets a folder's parent or access. Folders are noted with everything below them.
- `pg_cloudflare_files_settle()` compares after the writes, once a request; a refused write clears nothing. Called by `respond()` of `api.php` (every panel answer), `pg_cloudflare_files_notice($liveform)` (form screens), `pg_cloudflare_files_quick_answer()` (a value changed in a list), else at the end of the request, after the answer went out (API, MCP, Workspace, flows, jobs).
- `tests/cloudflare_files_test.php` finds every such statement and fails for a function that neither calls it nor is listed there with a reason. The file window is noted in `pg_explorer_handle()`.
- `get_access_control_type()` keeps its answer for the request, so the module reads the folder tree itself.

## Which addresses are cleared?
- `purge_cache` with `prefixes`: host and path of the file's name before the write, at the site's host and its "www." twin when the zone holds it; the name encoded and, for "[1]" or "(", also as a browser sends it; the short links that show the file, also under each language prefix.
- Why prefixes: Cloudflare keeps one copy per query string, and a purge by full address clears only the exact one. A prefix clears `?w=`, `?f=`, `?v=` and every other query with it, on every plan (Cloudflare's documentation, read 2026-12-23).
- Not cleared: the name asked for in other capitals, and a site alias on another host. Files `get_file.php` always sends as private (attachments, ERP and Workspace files) are never noted.

## What is the limit?
- 100 addresses (`pg_cloudflare_files_limit()`), what Cloudflare takes in one request on every plan. Past it one `purge_everything`: a free plan has five such requests a minute, so a list is never sent in parts. Time limit 8 s, one request.

## Does the switch "Clear it together with Pinegrap's cache" govern it?
- No. That switch is about Purge Cache and the upgrade; whoever turned it off still expects a private file to be private.

## What does the screen say?
- "The copies at Cloudflare were cleared.", or that everything was cleared because many files stopped being public. The File Manager shows it as a toast of its own (`cdn_message`, `cdn_cleared` in the answer, read in `api()` of `view_folders.php`).
- Refused: Cloudflare's reason and that it may give the copies out for up to a week; a warning that stays.
- No connection: the sentence about a CDN in front of the site, only when the request itself came through one (`pg_image_behind_proxy()`); otherwise nothing is noted, asked or said.
- The last two are also a Site Log line by SYSTEM with the first five names.

Related: docs/memory/platform/cloudflare-purge-together.md, docs/memory/platform/cloudflare-connection.md, docs/memory/platform/image-same-address.md
