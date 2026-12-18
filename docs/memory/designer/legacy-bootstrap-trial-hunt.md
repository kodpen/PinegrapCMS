---
name: legacy-bootstrap-trial-hunt
description: Bug hunt of the Bootstrap 5 trial design (2026-12-18): the lock on Make and Delete, an earlier trial's leftovers taken back, part places named after the copies; what read clean, what was left
module: legacy_bootstrap_trial
---

## What was read?
- `includes/fn/legacy_bootstrap_trial.php` (make, delete, take back, record, preview, card), the trial's POST and card in `legacy_to_designer.php`, the trial path of `design_preview.php` and `get_page_content.php`, the move's use of the record (`legacy_bootstrap_move.php`), `save_system_style()`, the Recycle Bin's style record. The converter itself was read by [[legacy-bootstrap-hunt]].

## What was fixed?
- Make and Delete run under one lock (`pg_lbs_trial_lock()`, named for the database). Symptom before: each read `trials.json` and wrote it back; a double click or two designers at once lost a record (its trial stayed as a design the card no longer knew) or gave one design two trials.
- Make takes back an earlier trial's copies (category `legacy_bootstrap:<old trial>:`) and files when that trial's row is gone and the Recycle Bin does not hold it (`pg_lbs_trial_is_leftover()`); no style row of the old id is touched, it may be another design's. Symptom before: a trial deleted in Visual Designs, or emptied from the bin, left them for ever, as the new record replaced the old one.
- Make loads `includes/explorer/recycle_bin.php` before `recycle_pages_styles.php` for that check: `pg_recycle_style_record()` reaches `pg_recycle_ready()`, and `legacy_to_designer.php` loads neither. Symptom before (#16390, fixed in #16404): Make after an earlier trial was deleted answered HTTP 500 "Call to undefined function pg_recycle_ready()", and every later Make of that design failed.
- A place pointed at a copy gets the copy's name as `sharedName` (the record keeps `names`, copy id => name; an older record reads them from the rows). Symptom before: the editor's layers and part frames of the trial, and of pages moved to it, named the Legacy part ("Header" for "Header (Bootstrap 5)").

## What read clean?
- Settings copied: head, body classes, collection, empty cell width, social position, meta tags, fonts, assets; the Theme file by id or as the activated theme, its copy when renamed, none when a row links it.
- Parts inside parts found to the end and their places re-pointed after every copy has its id; a half-way failure takes back the row, copies and files.
- Delete refused while pages (bin too) or folders use the trial or the editor has it open; files kept while another style links them; preview rows and prototype links of the trial removed.
- Preview: designers only, the trial must be the page's own design's, `no-store`, the override is for that page id only; the session is closed before it is emptied. Make and Delete refused while a move runs, a move refused while another runs.

## What was left?
- A trial in the Recycle Bin when a new trial is made (no stranded pages): its record is replaced, so emptying the bin later leaves its copies and files behind.
- A trial (or its Legacy design) deleted outside the card is never cleaned at that moment, only at the next Make of the same Legacy design.
- The lock was not run on a database (unit tests only). The leftover take-back was run on a sandbox in #16404 (Make, trial row removed, Make again), with no shared part placed.

Related: [[legacy-bootstrap-trial-design]], [[legacy-bootstrap-hunt]], docs/memory/workflow/bug-hunt.md
