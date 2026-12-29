---
name: pages-list-draft-folder
description: Every list, picker and gate of the panel judges a draft by the folder it is published to, as the Studio does; a page a person may not edit is not opened by its address (#21943, #21944).
module: page_list, designer
---

## Which folder decides who may edit a draft?
- The one it is published to, never the Drafts folder it sits in. Every other page: the folder it sits in. The rule is one, in `includes/fn/designer.php`:
- `pg_page_judged_folder($page_id, $page_folder)` one page; `pg_page_edit_access($page_id, $page_folder)` the gate for the signed-in user, used in place of `check_edit_access($page_folder)` wherever the thing opened or changed is a page.
- `pg_page_judged_folder_sql($folder_ids)` a condition on the table `page` for a list; `pg_page_draft_judged_folders()` the map page id => folder of all drafts in one read, for a list that walks its rows (`$judged[$id] ?? $page_folder`). Neither reads per row.
- A new list or picker of pages for a basic user takes one of these, never `page.page_folder IN (…)`.

- Who may view a draft, and who works on its form's records: `designer/draft-view-access.md`.

## What of a draft without a folder to go to?
No `page_drafts` row (a page moved in by hand), a folder that is gone, in the Recycle Bin or the Drafts folder itself: the top folder judges it; where Publish sends it: `designer/draft-publish-folder.md`. A page of a design taken off the site has a row and follows it. With no Drafts folder on the site no page is a draft.

## What did a User see before?
All My Pages listed no draft for who may edit the folder it goes to, while the Studio opened it. The access views of the list (Public, Private …) still go by the folder the page sits in: a draft is private until it is published.

## What happens when the Studio's address names a page the person may not edit?
- `pg_designer_open_page()` (`includes/designer_access.php`, called by `edit_system_style.php`) picks the page opened: the asked one when its access is `edit`; else the design's front page among those they may edit, with the reason as a toast that stays. The toast names a page only when its tab is shown (`locked`).
- None of the design's pages is theirs: the error screen "You do not have the right to edit any page of this design.", 403.
- The cause was that the screen marked the asked tab active whatever its access was; its boxes looked writable, though the save refused.

## Who may take a page's lock?
Only who may edit the page: `designer/presence` (`includes/panel/designer.php`) asks `pg_designer_page_access()` before `pg_collab_claim_page()`. When the right goes while the canvas is open, the lock is given up at the next beat, the canvas stays and the save refuses.

## What does the list cost?
20,000 pages, 5,000 of them drafts, a User with 11 folders (2026-12-27, sandbox): 54 queries before, 60 after, 29 → 37 ms; the count of queries does not grow with the pages. An administrator's list is unchanged. `page_drafts.folder_id` has no index; its 5,000 rows are read once per query.

## Which tests hold it?
`tests/page_draft_judged_folder_test.php` (the list's condition against the Studio's answer for every pair of rights, on SQLite), `tests/designer_read_doors_test.php` (the lock).
