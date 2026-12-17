---
name: cloud-file-picker-download
description: How the cloud picker's server side reads a picked Google, OneDrive or Dropbox file: the address per provider, the size limit, the streamed download and the store
module: cloud_file_picker
---

## How is the file taken?
- `pg_cloud_picker_source()` maps the choice: Google id `^[A-Za-z0-9_-]{10,200}$` → `drive/v3/files/<id>` metadata (name, mimeType, size) then `?alt=media`, with the token (401 renews once). Google Docs/Sheets/Slides (`application/vnd.google-apps.*`) are refused: no bytes.
- A Drive shortcut is refused as a shortcut (pick its file). A title without an extension, or ending in digits after the dot ("Scan 12.03.2025"), gets the one of its MIME type (`pg_cloud_picker_name_with_extension()`). Dropbox: https on `dl.dropboxusercontent.com` (or a subdomain of it) only, no user or port, no token; the host must be a plain DNS name (`pg_cloud_picker_https_host()`, also for OneDrive's download address).
- Size known up front over `pg_upload_limits()['file_max']` → refused before any fetch. The download streams into a temp file from `pg_cloud_picker_temp_file()` (removed at shutdown too, so a timeout or fatal leaves none) through `api_http_request()`'s `write` option (`pg_cloud_picker_write()` stops at the limit), so the private-address guard, pinning and TLS rules apply.
- The temp file goes to `pg_file_store_upload()` (`includes/fn/files.php`), the function every library upload uses: blocked names, the single-file limit, `prepare_file_name()`, `get_unique_name()`, the product image profile, the row, audit, `file.created`. It returns refusals; the caller logs them (so the rules run in tests without a database).
- `pg_panel_cloud_pick()` (`includes/panel/content.php`, exempt row with `token`): the session, a basic user with no edit right (403), `validate_token()`, then `cloud_action=token` or `pg_cloud_picker_store()`: a provider on offer (404), the folder right (`check_edit_access()`, 403) before downloading, and `pg_upload_folder_open()` again after it (a folder deleted or binned meanwhile is a named refusal); `design` only for role ≤ 1; no product image profile.
- Request fields are read through `pg_cloud_picker_field()`: a list sent under a field's name is empty, no PHP notice.

Related: docs/memory/platform/cloud-file-picker.md, docs/memory/platform/cloud-file-picker-onedrive.md
