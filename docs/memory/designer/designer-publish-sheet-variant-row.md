---
name: designer-publish-sheet-variant-row
description: The Publish sheet's row for a running experiment's changed variant: ticked it is written and stays a draft, unticked it is held; its sentence, result and Site Log line
module: experiments_sheet
---

## What does the Publish sheet do with a running experiment's variant?
- Changed, its row comes ticked and Publish is on for it alone. Ticked, the save writes it: its visitors see the change at once, it stays a draft and its experiment row does not change. Unticked, it goes into `hold` and waits in the editor.
- Architect (2026-12-31): this row in the sheet. Before it, Save and Ctrl+S on another tab held the variant while the sheet kept its box disabled: with nothing else changed Publish was off, and publishing any other page wrote it without a word.
- A variant that did not change, one whose experiment is set up or paused, a bundle's draft and a draft waiting for approval stay as in `designer-publish-sheet-held-row.md`: box off, saved off the site with any save.

## How does the code tell it apart?
- `_pgPublishRows()` sets `running` (`_pgVariantRunning(p)`) on a `held` row; `variantChanged(r)` in `pg_designer_publish.js` is `held` + `running` + `changed`, and `written(r)` joins it with the changed live pages in `defaults()` and `plan()`.
- It never enters `plan().publish`: those keys are put on the site, and the server refuses that for a variant (`pg_experiment_variant_hold_message()`).

## What does the row say?
- Its label stays "Held by an experiment"; the second line adds "Visitors who get this variant see the change; the page stays a draft."
- After the save it is listed under "Visitors who get the variant see it now", not as on the site and not as "off the site".

## What about a blocking finding?
- As on a changed live page: unticked and held until "Publish anyway" with a reason. The Site Log gets "variant page (x) was saved with a blocking Publish check finding: reason", only while the experiment runs.

Tests: `tests/designer_publish_sheet_test.php`.
