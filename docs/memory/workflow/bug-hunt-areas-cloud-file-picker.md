---
name: bug-hunt-areas-cloud-file-picker
description: Bug hunt of Upload File's cloud picker (2026-12-05): name extension from the MIME type and the Drive shortcut refusal fixed; what read clean, what was left
module: cloud_file_picker
---

## What was read?
- `includes/fn/cloud_file_picker.php` whole, its caller in `add_file.php` (the `cloud_action=token` and `cloud_provider` branches), `pg_file_store_upload()`, `prepare_file_name()` and `pg_upload_name_blocked()` in `includes/fn/files.php`, the `write` option of `api_http_request()`, `pg_connect_api()`.

## What was fixed?
- A Drive or OneDrive file whose title has no extension ("Scan 5 Dec", an image) was stored with its whole name as its type and served as `application/octet-stream`. `pg_cloud_picker_name_with_extension()` adds the extension of the reported MIME type (Google `mimeType`, Graph `file.mimeType`); a name that ends in `.xxx` keeps it (`cloud-file-picker.md`).
- A picked Google Drive shortcut was refused as "a Google Docs, Sheets or Slides file"; it is now named a shortcut, with the advice to pick its file.

## What read clean?
- The Dropbox host check, the Drive and Graph id patterns, the OneDrive redirect host check, the tenant check of the SharePoint token, the size refusal before and during the download, the 401 renewal, the temporary file removed on every failure.
- A name that only becomes a blocked one after transliteration ("shell.php" followed by a no-break space) is defused by `prepare_file_name()` itself: the dot turns into `_`.

## What was left, and why?
- A Drive title with a `/` ("2026/12 Fatura.pdf") keeps only the part after the last slash (`pg_basename()`); rare, and the cut is the tested defence of the name, so it was left.
- Files shared by link before 2021 may need the Picker's `resourceKey` (header `X-Goog-Drive-Resource-Keys`); not checkable without a live account, and the browser part is `assets/js/cloud_file_picker.js`.
- OneDrive items under Shared read through `Files.Read` may answer 403 ("HTTP 403"); not checkable without a work account.
