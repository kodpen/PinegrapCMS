---
name: site-keeper-restore
description: The way back of a large change of the Site keeper (site_keeper_restore.php): past 50 records in a run only what "Undo this run" can put back is written, and why a page design needs no rule here
---

## What is the restore point?
- Every change a run writes keeps what the record held (`ws_ai_changes`), and "Undo this run" puts them back together for 7 days. No copy beside that is made.
- Past a set number of records in one run (50; the row `ws_site_keeper_restore`, `{"records": 1 to 1000}`) `ws_keeper_held_more()` answers `large` for a change without a way back (`ws_agent_undo_reverse()`): it stays a proposal. One the permission holds by its name goes on.
- Counted over the whole run, a box tried again included; a record changed twice counts once. The job's log says once that the number was passed (`restore`).

## Why is there none for a page's design?
- A job never writes one: its page designs wait for a person (`workspace-flows-assist-page-design.md`). A step that lets the keeper apply designs has to bring the page's version here.

Tests: `tests/site_keeper_restore_test.php`, `tests/site_keeper_apply_test.php`.
Related: docs/memory/workspace/site-keeper-alone.md
