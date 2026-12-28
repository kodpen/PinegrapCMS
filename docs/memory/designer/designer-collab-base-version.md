---
name: designer-collab-base-version
description: Page Design Studio save refuses a page written by somebody else since the tab loaded it (lapsed lock, #11430): the tree base hash, notes left out, what the tab sends and gets back
module: page_base_version
---

## Why is the lock not enough?
A lock lapses after `PG_COLLAB_STALE` (65 s) without a heartbeat (laptop asleep, frozen tab). Another person may open the page, publish and leave; the first tab's next heartbeat claims the free lock and its Publish wrote its old tree over theirs with no message (#11430, found by the bug hunt #11429).

## How is the later save detected?
- Every editor page carries `baseHash` = `pg_page_base_hash()` of the stored tree it loaded (`includes/fn/page_base_version.php`; a converted classic page reads it from the row, since its tree is not stored yet).
- `designer/page_load` answers `baseHash` the same way (since #12490), so a tab opened later or laid again from the stored page carries it too.
- Behind the tree hash the base carries a digest of every page setting, after a dot (`pg_page_base_with_settings()`); the client sends the text back unread. What a changed setting does: `page-draft-to-live-hunt.md`.
- Publish sends `base_hash` with every page that carries a tree. The save path (`includes/designer_screen.php`, after the lock check) refuses the page when `pg_page_base_is_stale()` says the stored tree has another hash: skipped like a locked page, warning "The page "…" was changed by somebody else after you opened it, so your changes to it were not saved. Reload the editor to see the latest version."
- The reply's `pages` entries carry `base_hash` of each written page, read after the save's own merges; the tab adopts it. A refused page keeps its old base and stays unsaved, so it stays refused until reload, or until its lock was away and came back (`designer-collab-page-freed.md`).
- No base sent (an editor loaded before this fix, a picked-in page, the API) or a page without an id: not compared.
- A tab laid again from `designer/page_load` (History panel, a withdrawn waiting change) adopts the answer's `baseHash` in `_pgContentLay()`; before the bug hunt of 2026-12-09 a withdraw kept the old base, and the next save was refused when the page had been written meanwhile.

## What about a page deleted or binned since the tab opened it?
- `pg_page_base_refusal()` runs before the hash for every sent page with an id, base or not: a deleted row is skipped with "The page "…" was deleted after you opened it, so your changes to it were not saved."; a page in the Recycle Bin with "…was moved to the Recycle Bin after you opened it… Restore it from the Recycle Bin to edit it again."
- Why: the tree is unchanged, so the hash passed; the save then wrote the tab's `page_folder` and moved a binned page out of the bin, or answered "saved" for a row that was gone (bug hunt 2026-12-09).

## Why a hash and not page_timestamp or a counter?
- `page_timestamp` moves with the scheduled-publish job, the designs list and the API, which leave the layout alone (`page-schedule.md`).
- A write counter is a schema change; the hash needs none.

## What does the hash leave out?
- Node note props `_notes`, `_notes_by`, `_notes_at` at any depth: `designer/note_save` writes them into the stored tree while the lock holder edits (`designer-collab-notes-sync.md`).
- Encoding: the tree is decoded and encoded again, so `[]`/`{}` slots and escaping do not count.

Related: docs/memory/designer/designer-collab-locking.md
