---
name: bug-hunt-areas-page-revisions
description: The bug hunt of page revisions (2026-12-05, PR #13798): three History faults fixed, the page id reuse left as issue #13808 (fixed on the create side), what was read clean
---

## Which area was hunted?
- `includes/fn/page_revisions.php` and its callers: the save's seed and revision write, the panel actions `revisions_list` / `revision_get`, the History panel and its Load, the API's revision routes, the daily sweep and the Features retention boxes.

## What did the hunt's PR fix?
- History opened on "No revision has been recorded yet" until the list came, and kept saying it when the read failed. `loadRevisions(0)` now runs before the first `renderList()`, so the panel opens on "Loading…"; a failed read sets `revState.failed` and shows "The revisions could not be read.".
- A second click on "Show older revisions" before the answer appended the same rows twice: `loadRevisions()` returns while a list is on its way.
- A revision a release bundle wrote showed the bare word "bundle": `_sdRevisionSourceLabel()` names it "Release bundle" (Compare uses the same names).
- Tests: `tests/page_revisions_test.php` (`history_*`).

## What was left as an issue (#13808)?
- On MySQL 5.7 a page id is handed out again after a server restart; the new page inherits the deleted page's revisions (History, Compare, Load), as rows of a deleted page wait for the daily sweep. Fixed on the create side: `designer/page-revisions-reused-id.md`.

## What was read clean?
- Revision write: number taken in the INSERT, retries, id read back, the identical check, the seed before the UPDATE (also in `tree_search.php`), no seed on a dry run.
- Trim and sweep: count and age rules, the OFFSET, the pick of pages, the orphan delete, the state file; the Features boxes keep the stored value when empty.
- Panel actions need edit access; the API's list cursor and its limit (max 100 + 1 under the reader's 200), restore compares trees and keeps settings.

## What was seen and left?
- A loaded revision undone with Ctrl+Z still marks the page, so its next publish is labelled "Restored" (`p.restoredFrom` is cleared only after a save). A label only.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/designer/page-revisions-history-panel.md
