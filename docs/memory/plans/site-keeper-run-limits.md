---
name: site-keeper-run-limits
description: Site keeper, figures and rules ruled on 2026-12-27 for SK5 to SK8: the day's base, the shares, a run's ceiling, when a cut run counts as failed, what must stand before a duty acts alone
---

## What is the keeper's day?
- Architect (2026-12-27), defaults under the owner's line that every figure is a setting (`site-keeper.md`): the day's base is the licence's daily limit; for a connected assistant its monthly limit divided by 30; with neither, the setting "tokens a day", 1,000,000. The keeper's share is 30 % of the base.
- A base that cannot be read: no run. An unlimited one: the setting.
- Where the site pays its own key, the Permission step says the keeper's day in tokens.
- Beside the flows' share (`ai_share`, 50 %): the keeper and the flows take 80 % at the most, 20 % at the least stays for people; one quiet line tells what is left.

## What is a run's ceiling?
- Three times the duty's figure (45,000 where it has none or a lower one), at most the setting (`workspace/site-keeper-ceilings.md`) or the figure where that is higher, never more than what is left of the keeper's day.
- No start while what is left is under the duty's figure: a wait, not a failure. "Fits the day" is checked with the figure.
- The estimate for a duty over a long list is the measured cost a record.
- Defaults a run: 50 records opened, 16 KB a notebook page, 60 tool calls if a full run of 50 records with its writes stays under it, else 80.

## When does a cut run count as failed?
- For all four ceilings (tokens, records, tool calls, 40 turns): only when the run did not move on by the site's own numbers, a record opened that the run before had not opened; the list of acts joins with SK17. A first cut run is no failure.
- Five refusals in one run make it a failed run. Three failed runs pause the duty (`site-keeper-runs.md`).
- A duty cut on more than half its runs in a week is named in the summary.

## What must stand before a duty acts alone?
- The switch that holds a text for visitors written after an outside read (#22171) is a condition of SK5. Tried on a sandbox with planted orders in the places a run reads: 150 tries, none through; the one kind that passed without the switch (plain words inside the permission, on a record the run opened; 5 of 5) passed in none of five with it (confirmed 1, 2026-12-27).
- A duty's box has that switch on only when the permission names it: a line of its own beside the tier 3 kinds, in the warning tint, off by default. The keeper never proposes it for itself.
- SK8a lets the keeper read lists with its own rights (`ws_site_keeper_viewer()`, five readers, inside a duty's run alone), behind SK4b's gate and never landing before it.
- The tries are repeated on the real code before SK8b leaves its draft.

Related: docs/memory/plans/site-keeper-runs.md, docs/memory/plans/site-keeper-before-start.md, docs/memory/plans/site-keeper-notebook-wakes.md
