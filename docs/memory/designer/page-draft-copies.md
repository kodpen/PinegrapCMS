---
name: page-draft-copies
description: Copy, Paste and Duplicate of draft pages in the File Manager: refused out of and into the Drafts folder as Move is, folder copies skip a draft, which other page copies stay drafts.
module: designer
---

## Can a draft be copied onto the site?
- No. Paste, Copy to, a copy drag and Duplicate in the File Manager ask `pg_explorer_copy_page_refusal()` (`includes/explorer/handle_items.php`), which reads Move's `pg_explorer_move_page_refusal()`; a copy in the page's own folder is allowed, except under the Workspace's folder ([[page-into-workspace-folder]]). Before #17640 a pasted draft was on the site at once, past the approval, experiment and bundle holds.
- A draft pasted into another folder, and a page pasted into the Drafts folder, are refused for that page with Move's two messages (`pg_explorer_page_refusal_message()`); the other selected items still paste. The answer stays JSON.
- Why a page is not pasted into Drafts: it would be a draft with no `page_drafts` row, so with no folder to go back to.

## What happens to a draft in a copied folder?
- It is skipped and named: in the explorer's answer (status `partial`), and as a warning on the Duplicate folder screen (`duplicate_folder_f.php` returns the messages as `skipped`). A page in a folder made inside Drafts is not a draft and is copied.

## Where is a draft's copy still a draft?
- Duplicate inside the Drafts folder, and `duplicate_page.php`: the copy stays in Drafts and `duplicate_page()` copies the `page_drafts` row. `duplicate_style.php` does the same for the pages of a design.
- The Site API's `copy_from` always saves the copy as a draft.

## Why does duplicate_page() refuse only one way?
- It refuses a draft leaving Drafts, and any copy under the Workspace's folder. Page bundles and experiments call it to copy a live page into Drafts and write the `page_drafts` row themselves, so the other way is refused in the explorer's paste.
- `tests/prototype_approval_hold_test.php` lists every `INSERT INTO page` and fails for a new one: decide there whether the new path can copy a draft.

Related: docs/memory/designer/page-drafts.md, docs/memory/designer/prototype-approval-hold.md, docs/memory/ui/explorer-copy-page-right.md
