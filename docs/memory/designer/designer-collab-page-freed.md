---
name: designer-collab-page-freed
description: A page that becomes free in the Page Design Studio is read again before it opens for editing, unsaved work goes to History; a refused Publish leaves the page unsaved (#21189)
---

## What happens when a watched page becomes free?
- `_collabOpenPage()` reads the stored page (`designer/page_load`) while the window is still in view mode, lays it with its base hash (`_collabLayStored()` -> `_pgContentLay()`) when the hash differs, then opens it and says the page was changed meanwhile. Nothing written: "The page is free — you can edit it now." as before.
- Before, the old tree opened for editing and every Publish of it was refused by the base hash (`designer-collab-base-version.md`).
- The beat takes the lock first and the page is read after, so nobody writes between the two.
- The page's shared components are read again too (`_collabSharedAnew()`); one changed in this window keeps its change. A content editor's waiting change is laid over the page again.

## What else takes this road?
- Every way a lock is away and comes back: it lapsed (laptop asleep), "Take over the design", another page tab and back. `designer/presence` answers `since` (when this tab's lock was taken) and, when it differs from the `since` the tab sent, `changed`: the stored tree has another hash than the `base_hash` sent. An ordinary beat hashes nothing.
- Settings changed alone do not count as written while the window holds unsaved work: the save merges them.

## What if the window holds unsaved work?
- It is kept first as a snapshot in History, "Not saved: <page>", and the line names it and stays until closed. Without room in the browser nothing is laid and the window stays in view mode, saying so.
- A note alone is not unsaved work (`_collabOwnWork()`).

## What if the stored page cannot be read?
- View mode stays, with the reason in its strip (`_collab.why`) and "Check again"; every beat tries again.

## When does a page count as refused by a save that went through?
- The save's answer names it without its draft state, or not at all (`_pgSaveRefused()`). It is treated as a page held back from the save: baseline, automatic record and the "saved by" line stay, the browser asks before leaving.
- A save that fails as a whole (no line, signed out, 413, 502) never took the answer in, so it always kept all three.

## What is not covered?
- Shared components and the design's own files have no lock and no base: the last save wins. Tried for the design's stylesheets: one changed elsewhere while a designer's window is open goes back at that window's next Publish.
- Two windows of one person share one automatic record per page; the later edit overwrites it. The snapshot does not.

## Which frames of the Studio run no scripts?
- Compare, the other widths beside the canvas, the Prototype view's pictures, a component in Clean up. Each carries `data-pg-still` on `<html>`, or `assets/css/themes/base.css` opens every folded part as for a visitor without scripts (#21192).

Tests: `tests/designer_page_freed_test.php`.

Related: docs/memory/designer/designer-collab-locking.md, docs/memory/designer/designer-autosave.md
