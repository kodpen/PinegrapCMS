---
name: binned-folder-kept-on-edit
description: Edit Page and Edit Theme keep a page or theme in a binned folder when another field changes; the Folder select marks it "(in the Recycle Bin)"
---

## What was the symptom?
- Edit Page (`edit_page.php`) on a page whose folder was sent to the Recycle Bin (its address answers 410): the Folder select did not offer the binned folder (`select_folder()` skips the bin and all below it) and opened on "All Pages and Files". A Save that changed only the Title wrote the root folder, so the page left the bin and answered 200 again (issue #16575). Edit Theme had the same fault, fixed by #16539 (#16533).

## What do the screens do now?
- `pg_folder_options_keep_binned($options_html, $folder_id, $name, $bin_folder_ids)` (pure, `includes/fn/auth.php`) appends the stored folder, selected, as "<name> (in the Recycle Bin)" when it is the bin or inside it and `select_folder()` did not offer it. One wording, one helper: `pg_theme_file_folder_options()` (Edit Theme) calls it.
- `pg_page_select_folder($folder_id, $stored_folder_id)` uses it only when the selected folder is the stored one. Edit Page passes `$stored_form_folder` (a draft's publish folder, else `page.page_folder`). Add Page and the Pages list Modify Selected dialog pass none: a new page or a move never offers a binned folder.

## Does the save keep it, and can a page be moved into the bin?
- The save already kept it: `pg_page_form_folder_verdict()` returns '' when the posted folder is the stored one, before the bin check. Any other binned folder (or the bin itself) is 'missing': "The folder you selected no longer exists. Please select another folder.". Choosing a live folder still moves the page.

## Which other folder pickers were checked?
- Pages list quick edit: its Folder cell offers no bin folder and writes one field a call (`pg_page_quick_decide()`). Modify Selected writes a folder only when one is chosen. Duplicate (`duplicate_page_f.php`) and page bundles choose the folder in code, not from a form.

## Where are the tests?
- `tests/page_binned_folder_kept_test.php`, `tests/theme_file_save_test.php`.
