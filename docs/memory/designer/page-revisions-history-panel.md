---
name: page-revisions-history-panel
description: Who reads page revisions: list and get helpers, the panel actions, the History panel (empty state, Compare, Load/restore), the API pointer, tests
---

## What reads them?
- `pg_page_revisions_list()` (no trees) and `pg_page_revision_get()` (with tree); panel actions `designer/revisions_list` / `revision_get`, also for content-level roles who may edit the page (`pg_designer_revision_page_ok()`). API: `page-revisions-schedule-api.md`.
- History panel (`openSnapshotsPanel()`): revisions above local snapshots, 50 at a time; a page with no row says the next publish first records it as it is. It opens on "Loading…", a failed read says "The revisions could not be read.", and "Show older revisions" asks once while a list is on its way (#13798). Sources are named, `bundle` as "Release bundle".
- Compare (`_sdRevisionOpenCompare()`): the part `compare` with the revision left and the page now right, each side a chooser (`designer-compare-look-tab.md`); shared components the cache lacks are fetched first (#1111); its Code tab is a Myers line diff (`_sdLineDiff()`, 4000-edit cap).
- The editor's address with `&compare=<revision>` opens that comparison of the page named by `page` (`_sdRevisionCompareAsked()`); the Bundles screen links it.
- Load (`_sdRevisionRestore()`): the tree as unsaved work (one Ctrl+Z), refused in view mode; `revision_source: 'restore'` goes with the next save. Settings are shown, not restored: the question before Load says so, and names the shared components and files the tree needs that were deleted since (`pg_page_revision_gone()`, `gone` of `revision_get`; `_sdRevisionQuestion()`, #18482).
- Local snapshots live in the browser, one list for every design. Load puts their copy of each shared component back, and Publish writes it for every page: the question names the ones that differ, the design it was taken in and the deleted ones, which are not written (`_sdSnapshotShared()`, `_sdSnapshotQuestion()`, #18482). A snapshot the browser had no room for is said (`_sdSnapshotTake()`).
- A restore is a save, so the translated body (`page_translations`, keyed on the drawn body) is drawn again as after any publish. Tests: `tests/page_revisions_test.php`.

Related: docs/memory/designer/page-revisions.md, docs/memory/designer/page-revisions-schedule-api.md
