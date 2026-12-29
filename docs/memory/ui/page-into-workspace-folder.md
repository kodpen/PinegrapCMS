---
name: page-into-workspace-folder
description: No door files a page under the Workspace folder: Move, Paste, Duplicate, folder copies and moves in the File Manager and the API's folder_id / parent_id refuse it as Add Page does
module: auth
---

## Can a page be put into the Workspace folder?
- No, by any door. Add Page, Edit Page and the Pages list's bulk move refused it (`pg_page_form_folder_verdict()`, `pg_page_bulk_folder_ok()`); the File Manager and the API did not ask until #22957, so a page moved there could not be chosen that folder on its own form.
- The sentence is the page form's everywhere: "A page cannot be placed in the Workspace folder. Please select another folder." (`pg_page_workspace_text()`).

## Who asks?
- `pg_page_folder_in_workspace($folder_id)` (`includes/fn/auth.php`): the folder is the Workspace's own or below it. It reads `pg_folder_access_tree()`, and from the database a folder made earlier in the same request, which that tree does not hold: a copied folder's pages are judged by where the copy lies.
- Move of a page: `pg_explorer_move_page_refusal()` answers `workspace`, after `draft` and `into_drafts`. The page stays where it is, the other selected items still move.
- Paste, Copy to and Duplicate: `pg_explorer_copy_page_refusal()`. A copy beside an original already in the Workspace is refused too, since it would be a new page there. `duplicate_page()` asks the same for the Duplicate screens and for a copied folder's pages.
- A copied folder: its files and subfolders are copied, its pages are left out and the sentence is said once.
- A folder moved as a whole: `pg_folder_brings_pages($folder_id, $target_id)`. Refused, named, when the folder or one below it holds a page. A folder without pages moves; so does one that already lies in the Workspace, which brings no page in.
- API: `PATCH /pages/{id}` `folder_id` and `PATCH /folders/{id}` `parent_id` answer 422 `validation_failed` with the same sentence.

## What about a page that is already there?
- It stays, is edited and saved in its folder, and can be moved out. Restore in the Recycle Bin puts a page or folder back where it was, the Workspace included; dragging it from the bin into the Workspace is refused.

Tests: `tests/page_into_workspace_folder_test.php`, `tests/explorer_handle_items_test.php`.

Related: docs/memory/ui/settings-folder-pickers.md, docs/memory/designer/page-draft-copies.md
