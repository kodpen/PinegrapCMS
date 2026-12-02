---
name: after-launch-roadmap
description: Roadmap: the work the owner put after the launch (aimed at 1 January 2027), not given out before it: the addons table with AH4 to AH8, the Claude plugin bundle CB3 and CB5, the site problem report
---

## What is this list?
- Work the owner moved to after the launch. `php tools/free_work.php` may still list its steps as free: a coordinator gives none of them out until the owner opens it.
- The launch is aimed at 1 January 2027 (`decisions-made-product-104.md`).
- A new entry is added only on the owner's word, with the date and the decision file; an entry he opens is deleted from here.

## What waits until after the launch?
- Add-on system: the `addons` table and the steps AH4 to AH8 of `plans/addon-hook-system-steps.md` (the registry, `pg_hook_on()` / `pg_hook()`, the order screens' slots, the example add-on). Owner (2026-11-24). AH3, the one door, needs no table and is done before.
- GitHub in a channel, the acting part: a comment written from the channel, a check run again, an issue opened from a message. Owner (2026-11-29, `decisions-made-product-128.md`); the tracking part comes first.
- The house's own rich text editor, which follows CKEditor 4: its plan is written by the architect after the launch (`ui/rich-text-editor-own.md`). Owner (2026-11-30, `decisions-made-product-129.md`).
- The split of the designer's core (`assets/js/style_designer.src.js`): the architect's proposal, which the owner agreed with on 2026-11-30 (`workflow/large-files-proposal.md`).
- Claude plugin bundle: CB3 (the bundle in the plugin's repository) and CB5 (close-out) of `plans/claude-plugin-bundle.md`. Owner (2026-11-24): the directory asks for a demo.
- Site problem report: an opt-in summary of a site's own error records sent to the Kodpen API: SR2 to SR6 of `plans/site-problem-report-steps.md`. Owner (2026-12-02), in `plans/site-problem-report.md`. SR1, which sends nothing, is the architect's to give out before.

## What is held for another reason?
- Design template plans: paused (`coordinator-no-plans.md`).
