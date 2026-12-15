---
name: page-versions-hunt
description: Bug hunt of a page's revisions and their restore on the server (2026-12-15): nothing to fix; what was read clean and what was left
module: page_revisions
---

## What was the area?
- Where a page's earlier versions are kept and put back, server side: `includes/fn/page_revisions.php`, `includes/fn/page_versions.php`, the panel actions `designer/revisions_list`, `revision_get` and `compare_render`, the API routes `GET /design/pages/{id}/revisions` and `POST …/revisions/{no}/restore`, a release bundle's write and take-back (`includes/fn/page_bundles.php`), the daily sweep in `job.php` and Site Settings › Features › Page Revisions.
- Not the Page Design Studio's History panel and Compare (client code), which belong to the designer hunts.

## What did it fix?
- Nothing: no fault was found. Earlier hunts of the area: #4842, #5074, #11429, #12490, #13798, #13808.

## What was read clean?
- Writers of a page's tree: the page save, Find and Replace (`pg_tree_search_save_page()`), the Legacy design move (`pg_lbs_move_write_page()`) and the bundle publish all record the stored state first when the page has no row (`pg_page_revision_seed()`) and the new tree after; every `INSERT INTO page` drops the rows of a reused id.
- A revision is written under the page the save wrote, numbered in its INSERT and read back by its own row id; `pg_page_revision_written()` is kept per page id.
- Access: the panel actions need the page to exist and `edit` access (`pg_designer_revision_page_ok()`); the API restore needs a full designer owner and refuses a page open in the editor (409); every sub-action runs `validate_token()` first.
- Restore keeps the page's name, folder, settings, draft state and times; a tree equal to the page's writes nothing. A bundle's take-back restores tree, title and description of `revision_before`, and only while the page still holds the state the bundle wrote.
- Retention: `pg_page_revisions_expired()`, the trim's offset, the sweep's page pick and its orphan delete; a non-numeric settings box keeps the stored value.
- New versions: shape, start (folder right asked before the copy), discard order, publish under the bundle lock, the name cut to 100 characters.
- History rows escape the user name, title and source; the texts are translated (`php tools/check_lang.php` passes).

## What was left?
- Restoring a deleted design from the Recycle Bin (`pg_design_leftovers_restore()`) points its pages' trees at a component's new id when its old id is taken, without writing a revision; the page's earlier revisions keep the old id. It needs an id taken meanwhile (MySQL 5.7 after a restart), so it was not changed here.

Related: docs/memory/designer/page-revisions.md, docs/memory/designer/page-revisions-history-panel.md, docs/memory/designer/page-revisions-retention.md, docs/memory/designer/designer-new-version-server.md, docs/memory/designer/release-bundle-publish.md
