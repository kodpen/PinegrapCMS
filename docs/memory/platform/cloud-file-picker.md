---
name: cloud-file-picker
description: The File Manager Upload window's cloud picker (#3238, #3261; FS6): Google, OneDrive and Dropbox pickers hand back an id or link; the server downloads and stores it
module: cloud_file_picker
---

## What does it do?
- In the File Manager's Upload window (`#upload_modal`, `view_folders.php`), in the "Choose files" row: "Pick from Google Drive" / "Pick from OneDrive" / "Pick from Dropbox", drawn by `pg_cloud_picker_upload_parts()`; hidden in the backup folder. Decided in #3180 (owner chose it; architect: download on the server, the normal upload rules, no schema). It lived on Upload File (`add_file.php`) until FS6 (`ui/upload-file-retired.md`).
- The browser (`assets/js/cloud_file_picker.js`, bundle `cloud_file_picker.min.js`) opens the provider's picker and posts only `cloud_provider` + `cloud_choice` (Google: Drive file id; Dropbox: the Chooser's direct link, name, bytes) with the window's Folder, Description and Design File switch to the panel's `cloud_pick` action (`api.php?action=cloud_pick`, multipart, `software_token`). The answer is `pg_file_upload_answer()` (`files`, `failed`).
- After a stored file the script fires `pg-cloud-file-added` on the document (the answer and the folder); the File Manager closes the window, says the upload toast, offers undo and goes to the folder or reloads. The screen is never left, so no `send_to` is read (#13386 had a raw `send_to=javascript:…` run script).
- OneDrive: a window closed before its token came back is a cancel, no error sentence (#13386).

## When is a provider shown?
- Google: the Google app on Connected accounts is ready, has the option `picker_api_key` (a browser API key with the Picker API) and a client ID carrying the project number (`pg_cloud_picker_google_app_id()`), and the person has an active connection for purpose `file_picker`.
- Google app ready but not connected: a "Connect your Google Drive account" button (submit with `form=`, the hidden form after the upload form, return `view_folders.php?view=files&upload=1&picker_connect=1`, which opens the window and shows the connection's flash in the status line).
- OneDrive: the Microsoft app is ready and the person has connected `file_picker` with Microsoft, else its Connect button (`cloud-file-picker-onedrive.md`).
- Dropbox: the Dropbox app is ready (its app key is the Chooser's `data-app-key`); no account needed. The site's domain must be in the app's Chooser/Saver domains.
- Nothing set up: nothing shown (`pg_cloud_picker_choices()`).

## Why per person?
- Purpose `includes/connect/purposes/file_picker.php` is `owner => person`, Google `drive.file` only: the File Manager is open to role 3 (folder rights), and the site's account would show a role-3 user the site owner's whole Drive in the Picker.
- The Picker needs the person's token in the browser: `cloud_action=token` (POST, form token, JSON) answers it on each open.

## How is the file taken?
- `cloud-file-picker-download.md`.

## What is not there?
- A site with its own CSP must allow `apis.google.com`, `docs.google.com` (frame) and `www.dropbox.com`; the default policy is report-only. OneDrive opens in its own window.
- Tests: `tests/cloud_file_picker_test.php`.
