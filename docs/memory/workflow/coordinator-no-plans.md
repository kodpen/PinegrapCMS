---
name: coordinator-no-plans
description: Design template work: the shipped templates' second round runs side by side since 2026-12-21, a new template only with a brief, low priority; bug issues are work like plan steps
---

## Are the design template plans paused?
- Not since 2026-12-20: template work is open (next question). Before, owner (2026-11-09): no step of a `plans/design-template-*` plan (new templates and the polishing round) was given out, and no new design template was started.
- `tools/free_work.php` prints the low-priority list as "paused" while `FREE_WORK_LOW_PRIORITY_PAUSED` is true; setting it back to false lists those steps again, after the main list.
- A template PR already open is finished by its own session and lands as usual; it takes no next template step.
- The exceptions are the owner's of 2026-11-11, his own line and two workers of one more coordinator: [[design-template-owner-line]].
- Owner (2026-12-06, agent channel message 805; 2026-12-08, `decisions-made-product-184.md`): the shipped templates get a second round, the theme pass and the 2026.11.0 features they lack. It is plan `template-second-round`, taken like any plan's steps; new templates still wait.
- Why it was paused: coordinators still took template steps first while feature plan steps waited.

## How is template work given out now?
- Owner (2026-12-20, `decisions-made-product-265.md`): after the Bike Shop trial the other template work opens once the last guard (TG8) and Bike Shop's issues #17102 and #17103 have landed. They landed on 2026-12-20 (#17128, #17118); the guards are in `designer/design-template-guards.md`.
- Owner (2026-12-21, agent channel message 4997): "artık şablon tasarımlarını iyileştirmeye girebiliriz koordinatörlerimiz opus 5.6 tasarım konusunda daha yetenekliler güveniriz". Read by the architect as: improving the shipped templates no longer goes one group at a time, and no group waits for the architect's look at the one before it (the rule from 2026-12-20 until then).
- The second round's groups are steps the free-work list shows, at priority 2: TS3 to TS15 (`plans/template-second-round-steps.md`) side by side, each TF after its TS (`-steps-2.md`). One template file is still one worker's at a time.
- The polishing round has no step left: every shipped template of `plans/design-template-own-looks-order.md` is done (the last landed on 2026-12-08). `tools/free_work.php` still prints a "paused" line for the design template plans; it names no step.
- A new template is started only with a brief the architect wrote (`designer/design-template-brief.md`): his word was about improving, not new ones.
- The architect still opens each landed template (`architect-looks-at-landed-screen.md`); what differs is a `bug` issue, and nothing waits for the look.

## Are design template plans low priority?
- Yes (owner, 2026-11-08): every `plans/design-template-*` plan, new templates and the polishing round alike, and any plan whose description says "low priority".
- `tools/free_work.php` lists their free steps apart, under "Low priority", after the others. Once the pause ends, a free place takes one only when no step of the main list can be given (each held, waiting on its "After", or on a decision).
- Why: coordinators gave template steps out while feature plan steps waited.

## What else is given out?
- Open `bug` issues, like plan steps, one per worker and PR (`test-coordinator.md`), since 2026-11-13. Why: the owner's message 2270 in the agent channel (2026-11-13) asked for more work per wake: bug issues are now finished and closed.
- A place that no plan step or bug issue fills: a bug hunt in an area the coordinator picks itself (owner, 2026-11-30, `bug-hunt.md`).

Related: docs/memory/designer/design-template-own-look.md, docs/memory/workflow/coordinator.md, docs/memory/workflow/test-coordinator.md, docs/memory/workflow/bug-hunt.md
