---
name: live-theme-delete-other-screens
description: Which file deletes besides the File Manager keep the site's live theme (Edit Theme, All Design Files, Clean Up, the External API, a Workspace change), and how each says so
---

## Which screens beside the File Manager refuse to delete the live theme?
All ask `pg_recycle_live_theme_refusal($file)` before the first write (#17859); desktop or mobile activation is enough:
- Edit Theme (`edit_theme_file.php`): back on the same theme with the reason.
- All Design Files (it posts to `edit_files.php`): the chosen file is named with the reason, the other chosen files are deleted.
- The panel requests `designer_file` (delete, `includes/panel/designer.php`) and `delete_file` (`includes/panel/explorer.php`): `status` `error` with the reason in `message`.
- Clean Up of designs (`pg_cleanup_bin_file()`): the file stays and is listed with the reason among the ones that could not be removed.
- A Bootstrap trial that is deleted (`pg_lbs_trial_take_back()`): the trial's copy of the theme stays, without a message, when it was activated.
- The External API's file delete (`api_files_delete()`): 409 `live_theme` with the reason, in a dry run too.
- A file delete proposed in the Workspace: `ws_change_delete_blocked()` (`includes/workspace/changes.php`) is asked when it is proposed, applied and run in bulk, so the card of a theme activated after the proposal fails with the reason.
The access checks still come first, and a theme that is not live is deleted as before.

## Why do Clean Up and the trial need the check?
- Clean Up's list leaves out `files.theme` = 1 only. Edit Theme opens any design stylesheet by its id and can activate it without setting `theme`, so a live one can be on the list.
- A trial's copy has `theme` = 1, so All Themes lists it and it can be activated.

## What does a new delete path need?
- Read `activated_desktop_theme` and `activated_mobile_theme` with the row: without the columns the function sees no live theme and answers ''.
- Load `view_folder_and_files_f.php`, not `includes/explorer/recycle_bin.php` alone: the message is built with `pg_explorer_own_name()`, which is defined there.
- Test: `tests/live_theme_delete_screens_test.php` reads the source of every path for the columns, the load and the order.

Related: docs/memory/ui/explorer-live-theme-refusal.md
