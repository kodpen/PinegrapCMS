---
name: problem-report-faults-update
description: Plan problem-report-faults, part update: PF12 closes the window PF11 found, an update stages its files, puts only changed ones in place by rename, entry points last
---

## PF12: an update never leaves a cut or missing file
- PF11 found it (`platform/update-replace-window.md`): the replace step writes every file over the live tree for 1 to 3 s, so a request meets cut, empty or missing files. Two of the three fatals are this; the third is a rollback deleting in package order.
- Architect (2026-12-21): ways A, B and C together, a change of how files are written, not of what the product does. No request is held. Holding requests with a 503 (D) is the owner's and is not asked now: it is asked only if a build with PF12 still shows fatals inside a replace. Dropping the errors from the report (E) is not taken.
- Do, in `pg_extract_archive()` for Software Update, a beta build and Repair Software: extract into a folder under `data/temp` on the same disk and prove it there; then only a file that is new or whose content differs from the live one is put in place, by `rename()`; where a rename fails (a locked file on Windows) the file is copied as today and counted in the result.
- Order: added files first, changed ones next, entry points last (`init.php`, `functions.php`, the root scripts). `pg_update_rollback()` goes the reverse way and deletes added files last first.
- Free disk is checked before anything is written; too little refuses the update with a sentence, nothing changed.
- Repair compares with the file on the disk, never with a stored list, so a tampered file is still rewritten.
- Tests for the changed set and the order as pure functions. On a sandbox PF11's sampler runs through an update, a rollback and a Repair: no cut file, no "Failed opening required".
- After #17237. About 700 lines; no schema. The PR corrects `platform/update-replace-window.md`.

Related: docs/memory/plans/problem-report-faults.md, docs/memory/platform/update-replace-window.md, docs/memory/platform/update-backup-rollback.md
