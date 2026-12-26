---
name: long-steps-place-in-database
description: Why the update to 2026.11.0 paused without end on a site with many large designs (#21280): three steps, one file, three walks; the place and the end of a walk in config_text; when a walk pauses
module: designer_block_rule_fixes
---

## What was the symptom?
- "The update can pause without end" (#21280): the steps 11.0.340, 11.0.343 and 11.0.349 call one runner and shared one file in `data/temp`. The step that had walked everything deleted it, so the next pass walked every design again, for each of the three. Three walks had to fit into one pass of 30 s; else the third never ended.
- The file was trusted for ten minutes: a database restored in that time was gone on with behind the rows that came back.

## Where does a walk keep its place now?
- In a `config_text` row: `install_place()` and `install_place_keep()` in `includes/migrations/runner.php`. It is in every dump, so a restored database brings the place that fits its rows, or none.
- `block_rule_fixes` (11.0.340, 11.0.343, 11.0.349): the md5 of the list, each table's last id and count, then `done`. `lead_repair` (11.0.336): the last contact and the rows written, then `done`. `consent_from_trail` (11.0.385) was built so. The mark of 11.0.206 is a row too: `core/campaign-profile-switch-mark.md`.
- The end is kept as well: the steps after a walk pause too, and every pass runs the version from its first step.
- `config_text` is there from 11.0.48 on. 11.0.32 runs before it, so on an update from a release its first pass keeps nothing; the second reads the rows once more and keeps `done` (`theme_light_selector`). Before, it read every design in every pass: on 1.5 GB of designs most of the 30 s.
- `install_place_keep()` writes with `db()`: a write that fails stops the version with its message. A step that pauses with no place kept would never end.

## When does a walk pause?
- On `install_slice_spent($since)`: the 30 s are spent and the walk had ten seconds of its own. The steps before it may have read past the budget; on the budget alone the walk then did one record a pass.
- 11.0.32 counts its ten seconds from the first row it rewrote in the pass, as it reads the finished rows again before.

Related: docs/memory/release/migration-long-steps.md, docs/memory/designer/block-rule-fixes.md, docs/memory/visitors/lead-touch-repair-step.md
