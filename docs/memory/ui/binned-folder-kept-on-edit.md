---
name: binned-folder-kept-on-edit
description: Edit Page and Edit Theme keep a page or theme in a binned folder when another field changes; one sent to the Recycle Bin itself takes no other folder until it is restored (#17409)
---

## What was the symptom?
- Edit Page (`edit_page.php`) on a page whose folder was sent to the Recycle Bin (its address answers 410): the Folder select did not offer the binned folder (`select_folder()` skips the bin and all below it) and opened on "All Pages and Files". A Save that changed only the Title wrote the root folder, so the page left the bin and answered 200 again (issue #16575). Edit Theme had the same fault, fixed by #16539 (#16533).

## What do the screens do now?
- `pg_folder_options_keep_binned($options_html, $folder_id, $name, $bin_folder_ids)` (pure, `includes/fn/auth.php`) appends the stored folder, selected, as "<name> (in the Recycle Bin)" when it is the bin or inside it and `select_folder()` did not offer it. One wording, one helper: `pg_theme_file_folder_options()` (Edit Theme) calls it.
- `pg_page_select_folder($folder_id, $stored_folder_id)` uses it only when the selected folder is the stored one. Edit Page passes `$stored_form_folder` (a draft's publish folder, else `page.page_folder`). Add Page and the Pages list Modify Selected dialog pass none: a new page or a move never offers a binned folder.

## Does the save keep it, and can a page be moved into the bin?
- The save already kept it: `pg_page_form_folder_verdict()` returns '' when the posted folder is the stored one, before the bin check. Any other binned folder (or the bin itself) is 'missing': "The folder you selected no longer exists. Please select another folder.". Choosing a live folder still moves a page that was carried in with its folder: it has its own name and no bin record.

## What about a page, theme or file sent to the bin itself?
- It sits in the bin folder under a parked name (`pgbin_<id>_…`) with a `recycle_bin` record. `pg_folder_holds_binned_row($folder_id, $bin_id)` (pure, `includes/fn/auth.php`) tells it by the folder it is stored in; every save that writes a folder asks it and refuses another one. Only a restore, or a drag in the File Manager, takes it out.
- Edit Page: `pg_page_form_folder_verdict()` answers 'binned': "This page is in the Recycle Bin. To move it to another folder, restore it in the File Manager first." The Pages list's quick edit uses the same verdict. Folder offers the bin alone, with that sentence under it; the other fields still save. A form opened before the page went to the bin comes back with the parked name (`pg_binned_row_form_name()`), or the next Save would rename the page in the bin.
- Edit Theme and the Themes list's quick edit: `pg_theme_file_folder_refusal()` answers 'binned'. Modify Selected of the Pages list: `is_binned` in `pg_page_bulk_decide()`, the page is left where it is and the notice says so. Modify Selected of the design files list (`edit_files.php`) and the File Manager's bulk file edit skip the file and name it.
- Symptom before (#17409): the page went live as `pgbin_<id>_<name>` and kept its bin record.
- Already refused a binned row: the external API (pages, folders), the Workspace's page and file changes, the Page Design Studio's save, the File Manager's file window. Folder settings write no parent, and a style has no folder.

## Which other folder pickers were checked?
- Pages list quick edit: its Folder cell offers no bin folder and writes one field a call (`pg_page_quick_decide()`). Modify Selected writes a folder only when one is chosen. Duplicate (`duplicate_page_f.php`) and page bundles choose the folder in code, not from a form.

## Where are the tests?
- `tests/page_binned_folder_kept_test.php`, `tests/theme_file_save_test.php`, `tests/page_bulk_edit_test.php`.
