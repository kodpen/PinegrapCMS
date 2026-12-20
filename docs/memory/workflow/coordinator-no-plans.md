---
name: coordinator-no-plans
description: Design template plans are paused (2026-11-09) but for the lines the owner opened on 2026-11-11, and low priority (2026-11-08); open bug issues are work like plan steps; bug hunts fill the rest
---

## Are the design template plans paused?
- Yes, for now (owner, 2026-11-09): no step of a `plans/design-template-*` plan (new templates and the polishing round) is given out, and no new design template is started.
- `tools/free_work.php` prints the low-priority list as "paused" while `FREE_WORK_LOW_PRIORITY_PAUSED` is true; setting it back to false lists those steps again, after the main list.
- A template PR already open is finished by its own session and lands as usual; it takes no next template step.
- The exceptions are the owner's of 2026-11-11, his own line and two workers of one more coordinator: [[design-template-owner-line]].
- Owner (2026-12-04): new templates still wait, and polishing the shipped ones widens to what a template lacks (`decisions-made-product-154.md`). That work was plan template-refresh, now closed (`designer/design-template-refresh-rules.md`). A template's `-1` and `-2` of the polishing round follow its feature change, given out by the same coordinator, at most two workers on the round at a time (his number of 2026-11-11). No new template is started.
- Owner (2026-12-06, agent channel message 805; 2026-12-08, `decisions-made-product-184.md`): the shipped templates get a second round, the theme pass and the 2026.11.0 features they lack. It is plan `template-second-round`, taken like any plan's steps; new templates still wait.
- Owner (2026-12-20, `decisions-made-product-265.md`): after the Bike Shop trial the other template work opens once plan `template-guards` has landed TG8 and Bike Shop's issues #17102 and #17103 are fixed; until then this pause stands. Then the second round is given out one group at a time, and a new template only with a brief.
- Why: coordinators still took template steps first while feature plan steps waited.

## Are design template plans low priority?
- Yes (owner, 2026-11-08): every `plans/design-template-*` plan, new templates and the polishing round alike, and any plan whose description says "low priority".
- `tools/free_work.php` lists their free steps apart, under "Low priority", after the others. Once the pause ends, a free place takes one only when no step of the main list can be given (each held, waiting on its "After", or on a decision).
- Why: coordinators gave template steps out while feature plan steps waited.

## What else is given out?
- Open `bug` issues, like plan steps, one per worker and PR (`test-coordinator.md`), since 2026-11-13. Why: the owner's message 2270 in the agent channel (2026-11-13) asked for more work per wake: bug issues are now finished and closed.
- A place that no plan step or bug issue fills: a bug hunt in an area the coordinator picks itself (owner, 2026-11-30, `bug-hunt.md`).

Related: docs/memory/designer/design-template-own-look.md, docs/memory/workflow/coordinator.md, docs/memory/workflow/test-coordinator.md, docs/memory/workflow/bug-hunt.md
