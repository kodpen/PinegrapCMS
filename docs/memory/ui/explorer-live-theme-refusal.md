---
name: explorer-live-theme-refusal
description: The File Manager refuses to delete the site's live theme (desktop or mobile): bin, permanent delete, a folder holding it; which other screens still delete it
---

## What happens when the site's live theme is deleted in the File Manager?
- It is refused, for every role: "… is the live theme of the site, so it cannot be deleted. First activate another theme in All Themes." Live means `files.activated_desktop_theme` or `files.activated_mobile_theme` is 1.
- In a selection only that file is refused; the others go and the answer is `partial` with the reason.
- A folder that holds it, at any depth, is refused as a whole and the message names the file.
- A theme that is not live goes to the bin as before.

## What does the refusal offer?
- The toast has an "All Themes" button for a designer or an administrator: `live_theme_url` in the answer (`pg_recycle_live_theme_url()`), drawn by `liveThemeAction()` in `view_folders.php`. Other refusals have no button.

## Which paths ask?
- `pg_recycle_live_theme_refusal($file)` and `pg_recycle_live_theme_folder_refusal($folder_name, $themes)` (`includes/explorer/recycle_bin.php`) answer the message or ''.
- To the bin: `explorer_recycle_delete` (file and folder), `pg_recycle_file()`. Permanent: `explorer_delete_files`, `pg_recycle_hard_delete_item()`, `pg_delete_folder_recursive()`; so Empty bin and the daily purge keep a parked file that is live too.
- `explorer_delete_check` lists it as a blocker. Test: `tests/live_theme_delete_test.php`.

## Why is it refused?
- The bin renames a parked file to `pgbin_…` and makes it private, and the pages read the live theme's name from its `files` row: the whole site lost its styling at once, with no warning (#17780).

## Where is it seen before trying?
- The detail panel has a row "Live theme of the site" with the devices it is activated for, linked to All Themes for a designer or an administrator (`item.live_theme` of the listing, `pg_explorer_live_theme_label()`).
- "Where is it used?" in the detail panel begins with the group "Live theme of the site": "Activated for Desktop" / "Activated for Mobile", linked to All Themes for a designer or an administrator (`pg_explorer_file_usage_live_theme_items()`).

## Do rename and move still work on it?
- Yes. The row's new name is what the pages load, and the folder is not part of a file's address.

## Which screens still delete a live theme?
- All Themes has no delete. Edit Theme and All Design Files delete a file for good without asking; the External API's file delete and a file delete the Workspace assistant proposes move it to the bin with their own code. None of them goes through the functions above (#17859).
- The design clean-up is no such path: it never lists a theme (`files.theme`).

Related: docs/memory/ui/explorer-folder-bin-rights.md, docs/memory/core/recycle-bin-stale-records.md
