---
name: cloud-file-picker-hunt
description: Bug hunt of the cloud file picker (2026-12-17): files read, the five faults fixed, what read clean, what was left
module: cloud_file_picker
---

## What was read?
- `includes/fn/cloud_file_picker.php`, `assets/js/cloud_file_picker.js`, `includes/connect/purposes/file_picker.php`, `pg_panel_cloud_pick()` and its row in `includes/panel/actions.php`, `pg_file_store_upload()` and the name rules it uses (`includes/fn/files.php`), `api_http_request()`'s address check, pinning and write option.

## What was fixed?
- Download host (tightens which addresses the picker downloads): the Dropbox link and OneDrive's download address are taken only when the host is a plain DNS name, with no control character or backslash anywhere (`pg_cloud_picker_https_host()`).
- Title ending in digits: a Drive or OneDrive title such as "Scan 12.03.2025" was kept as it was, so the file was stored with type `2025` and the library did not see an image. Digits alone after the dot are now no extension and the MIME type's is added.
- Request fields: `cloud_provider[]=x`, `folder[]`, `description[]` were cast to "Array" with a PHP notice; `pg_cloud_picker_field()` reads a list as empty.
- Temp file: a request cut short (the 660-second limit, a fatal while the file is stored or shrunk) left the download, up to the upload limit in size, in the system temp folder. `pg_cloud_picker_temp_file()` registers its removal at shutdown.
- Folder after the download: the folder was checked only before a download that can take minutes; one deleted or binned meanwhile got the file in no listed folder. It is checked again and the refusal says "The folder was deleted or moved to the Recycle Bin while the file was downloading."
- Tests: `tests/cloud_file_picker_hunt_test.php`.

## What read clean?
- Google and OneDrive ids (strict patterns, no path reaches the API), Google Docs/Sheets/Slides and shortcuts refused by name, OneDrive items without a file facet refused, the size cap while streaming (a missing or wrong length cannot pass it), a 401 renewed once, the redirect host list for OneDrive, the private-address guard and pinning.
- Name rules through `pg_file_store_upload()`: blocked names and double extensions (`x.php.jpg`), dotfiles, path parts (`pg_basename()`), unique name in the library.
- CSRF and roles: session, basic user without edit right (403), `validate_token()` before the token answer and the download, `design` only for role ≤ 1, a provider not on offer 404.
- JS: a picker closed or cancelled with nothing chosen gives the button back with no error; OneDrive's origin and channel checks.

## What was left, and why?
- Errors from the HTTP layer (curl's own text, "The address does not resolve.") reach the person in English inside the translated sentence: `includes/api/outbound/http.php` is shared by every outbound call, outside this area.
- Whether Dropbox ever answers a direct link with a redirect (not followed): not verifiable without a live account.
