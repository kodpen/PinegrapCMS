---
name: draft-publish-folder
description: The folder a draft is published to when its own is in the Recycle Bin or deleted; when a person must choose one, and what each way to publish does then.
module: designer, page_schedule, page_bundles, picker, prototype_links
---

## Which folder does a draft go to?
Architect (2026-12-28, agent channel request 10594): publishing never puts a page where more people can open it than could in the folder it came from, unless a person chose that folder. `pg_page_draft_publish_place($page_id)` (`includes/fn/designer.php`) decides for every path:

| The folder in `page_drafts` | The page goes to |
|---|---|
| exists, outside the Recycle Bin | that folder |
| none was ever kept | the top folder |
| in the Recycle Bin, was open to everybody | the top folder, and the publish says so by the folder's name |
| in the Recycle Bin, was not open to everybody | none: a person chooses |
| deleted for good | none: a person chooses |

`pg_page_draft_publish_folder()` answers the folder's id, 0 for "a person chooses"; new code must handle the 0. Whether a binned folder was open is read with the folders above it as they stood before the bin (`pg_binned_folder_type()`).

## What does each path do when a person must choose?
- Studio: Page Folder in Settings › Page stands empty ("Choose a folder") with the gone folder named; the Publish sheet marks the page and has the same field under it, and Publish puts the cursor there. A Save keeps the draft as it is.
- Edit Page: the Folder field stands empty with the same words; saved empty, nothing about the folder changes.
- External API (`POST /design/pages/{id}`): 422 on `publish_at`, also for a time ahead and in a dry run.
- A planned time: the draft stays and the reason is in the job's log line; designs list: the page is held back with its reason.
- Release bundle: its check refuses the page, so nothing of the bundle is published. Assistant: the card is refused with the same sentence.

The sentence, and the note for a folder that was open, come from `pg_page_draft_folder_said($page_id, $name)`; nobody writes their own.

## Who may work on such a draft?
Judged by the top folder (`pg_page_judged_folder()`): whoever may edit it, and a manager and above. A view right alone does not open it (`draft-view-access.md`), and a preview link treats the page as private.

## Which test holds it?
`tests/draft_publish_folder_test.php`; `page_draft_judged_folder_test.php`, `page_schedule_hold_test.php`, `designs_list_held_drafts_test.php`.
