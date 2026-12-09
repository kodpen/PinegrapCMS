---
name: bug-hunt-areas-legacy-bootstrap-trial-move
description: The bug hunt in a Legacy design's Bootstrap 5 trial design and the page moves to it (2026-12-09): what was fixed, what was read clean, what is left
module: legacy_bootstrap_trial
---

## Which area was it?
- `includes/fn/legacy_bootstrap_trial.php` and `includes/fn/legacy_bootstrap_move.php`, the "Towards Bootstrap 5" card of Move to the Page Design Studio ([[legacy-bootstrap-trial-design]], [[legacy-bootstrap-move]]); the screen `legacy_to_designer.php` and `design_preview.php` read only.

## What was fixed?
- A trial design put in the Recycle Bin from Visual Designs drops off the card (`pg_lbs_trial_of()` reads no row), and "Make a trial design" came back. A second trial replaced the first's line in `trials.json`, so once the first was restored its moved pages were never listed under "Send back" again and could not return to Legacy.
- "Make a trial design" now refuses while a page is still on a trial it was moved to: `pg_lbs_move_stranded_pages()` (kept files of pages not on the Legacy design), pure part `pg_lbs_move_stranded()`.

## What was read and found clean?
- Make: the Bootstrap 3 test shared with the card, one trial per design, the asset rows, file copies and their names, the theme file named once, a failure taking everything back, a second trial after Delete.
- Delete: refused while pages (bin too), folders or the editor use the trial; copies and files kept while something else links them.
- Preview: designers only (`pg_designer_is_full()`), the page's own design's trial only, `no-store`, a page with no tree of its own drawn from the converted design tree.
- Moves: only the Legacy design's pages out of the bin, a page of another design left out, the kept tree written before the page, both revisions, refusals checked again per page, Send back one or all, a page changed on the trial keeps its edits in History, the run's lock, a demoted designer or a deleted trial ending it, tokens on every form and on the run's requests, texts through `lang()`.

## What is left?
- Two designers pressing Make (or a move) in the same second can both pass the "already one" check: no lock around the start. Rare; left.
- A run step that dies with a PHP error is tried again on every tick and holds every other move; the bulk move to the Page Design Studio has the same shape (`legacy-to-designer-run.md`).
- A trial restored from the bin under a new id (its old id taken meanwhile) no longer matches its `trials.json` line; style ids are not reused in practice.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/designer/legacy-bootstrap-move.md
