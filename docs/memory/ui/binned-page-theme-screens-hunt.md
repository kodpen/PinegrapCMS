---
name: binned-page-theme-screens-hunt
description: Bug hunt of Edit Page, Edit Theme, their lists and the Site API with pages and themes in the Recycle Bin (2026-12-22): a binned theme is not made the live theme; what read clean, what was left
module: theme_list_edit
---

## Can a theme in the Recycle Bin be made the live theme?
- No. `pg_theme_file_form_validate()` refuses it on the switch: "This theme is in the Recycle Bin. To activate it, restore it in the File Manager first." It covers a theme sent to the bin and one in a folder below it, for Edit Theme and the All Themes quick edit.
- `pg_theme_file_bin_activations($posted, $stored, $folder_id, $bin_folder_ids)` (`includes/forms/theme_file_form.php`, pure) gives the refused fields. A live theme that went to the bin keeps its activation when another field is saved, and may be switched off.
- Edit Theme draws a refused switch disabled with the reason under it; the list draws the cell as text.
- `liveform::output_field()` drops a `disabled` attribute, so the screen puts it into the rendered input.
- Symptom before: the live theme was taken off, every page linked `/pgbin_<id>_<name>.css`, and visitors got a page instead of CSS: an unstyled site.

## What does Edit Page say when a binned page with submitted forms is deleted?
- `pg_page_form_submissions_text($binned)` (`includes/forms/page_form.php`): the submitted forms go first, until then the page stays in the bin. Only a live page is told to move to a private folder; a binned one takes no other folder.

## Under which name does Download File save a binned theme?
- Its own: the button is a link with `download`. The address keeps the parked name, as every link does (`binned-row-name-kept.md`).

## What was clean?
- Edit Page saves a standard, home, custom layout, custom form, scheduled and draft page in the bin with folder and name kept; no `pgbin_` text on Edit Page, Edit Page Layout, Generate Layout or the two lists.
- A page a menu item or a setting points at, and one with revisions, saves in the bin and keeps both after Restore; visitors get 404 at its own address and 410 at the parked one.
- Home is refused with its reason; the schedule skips a binned page; Restore gives back name, folder and draft, "[1]" with a note when the name is taken.
- Quick edit refuses name and folder; Modify Selected changes the rest and says why the folder stayed.
- An editor with rights on a binned folder saves the page in it, and gets "Access denied." for a page in the bin itself.
- Delete on Edit Page removes the page and its bin record. Deleting a binned theme on Edit Theme leaves a record the bin leaves out of its lists and counts.

## What was left?
- Issues for shared code: File Manager sends the live theme to the bin without a word; `GET /pages/{id}` tells a binned page's parked name.

Tests: `tests/theme_bin_activation_test.php`, `tests/page_binned_delete_refusal_test.php`.
