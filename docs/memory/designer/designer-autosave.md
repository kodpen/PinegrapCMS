---
name: designer-autosave
description: Page Design Studio autosave: one browser entry per design, page and window, kept until the server has it, five a page, oldest removed for room, one notice when a write fails (#21264).
---

## Where does the editor autosave?
- In `localStorage`, key `pinegrap_designer_autosave_v2:<design id or new>:<tab key>~<window>` (`_autosaveKey()`, `assets/js/style_designer.src.js`), written 2.5 s after an edit (`scheduleAutosave()`, `_doAutosave()`).
- It holds the tree, and of the design's settings and the shared components only what the window changed, each with the version it started from (`_sdUnsavedRecord()`). Loading one later puts nothing old over what was saved since, and its Publish asks where both changed (`design-base-version.md`).
- The window part is new at every load of the editor: two windows on one page, or one that was reloaded, never write over each other's entry. Before #21264 the later edit overwrote the other window's work, and its Publish removed it.
- A pending write is flushed before a save and before a tab switch (`_sdAutosaveFlush()`); the tab switch used to drop it.

## Who offers it back?
- The "Unsaved work" prompt (`checkAutosaveRestore()`) only for a page never saved (the blank first tab of a new design, key `new:new1`) and for a shared component opened on its own (`?component=`, tab key `c<id>`), refusing entries older than 7 days.
- Both name what is open (`_sdAutosaveName()`): the design, or for a component opened on its own that component. The entry's `styleName` is always the design behind it (#21927).
- For a saved page the History panel's Autosave rows, one a window, newest first, each saying "this window" or "another window, or before a reload" (`_readAutosavesAsSnapshots()` in `openSnapshotsPanel()`). Their Load and Delete, and a snapshot's Load, ask with `pgConfirm()`; a press in that question leaves the History panel open (`onOutside()`).

## When is an entry removed?
- After the server answered a save with success: this window's entries of the pages it sent, under the keys they had when the save started, if no newer than the save, and those loaded into it (`_sdAutosaveForget()`). Another window's entry stays. An edit made during the request keeps its entry; pages held back by the Publish sheet, and pages the server refused, keep theirs.
- Never before the reply. `prepareFormData()` used to remove the entry before sending, so a refused save ("Page name is required.", a session signed in as another user) lost the work on reload (#8999, fixed in #9106).
- On editor start (`_sdAutosaveSweep()`): unreadable entries, entries older than 7 days, all but the newest 5 of a page and 40 of the site (`AUTOSAVE_PER_PAGE`, `AUTOSAVE_TOTAL`), and after one day those of tabs no reload brings back (any tab key but `p<page id>`, `new1` and `p0`: new tabs `new<time>_<n>`, template tabs). Entries of other designs and deleted designs go with the 7 days.
- When a write does not fit (`_sdAutosaveWrite()`): the oldest other entries one by one, retrying after each.

## What does the user see when it fails?
- One warning per editor session that stays until closed: "Autosave is not working: this browser did not keep the changes (its storage for this site may be full). Save to keep them." Before, `_doAutosave()` swallowed the error; one browser held 68 entries filling 5.2 MB of its 5 MB, and no autosave fitted (#8998).

## What does a new design offer?
- The newest entry of `new:new1`; the prompt offers "No, Delete". Older ones are in History's Autosave rows of a new design's first tab.

## What does a save reply that is not JSON say?
- A 200 that is not the editor's JSON is the token check's page or the sign-in page: the toast says the session may have ended or another user signed in, and to sign in again in another tab and save again, or reload and load the Autosave from History. "Publishing failed." stays for a JSON reply without a message.

Tests: `tests/designer_autosave_test.php`.
