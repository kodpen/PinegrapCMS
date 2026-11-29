---
name: logic-walk
description: A logic walk (owner 2026-11-29): one screen opened on a sandbox with seeded data and walked as a person's task, held against six questions; areas named by the architect; the first four on Welcome
---

## What is a logic walk, and why?
- Owner (2026-11-29, agent channel message 15991): "bu tarz küçük görünen ama etkileyen mantıksal hataları da tespit etmemiz gerekiyor nasıl bir yol izlemeyi önerirsin? welcome dan başlayalım."
- "This kind": a count of 48 that stayed after its notifications were deleted, a count on a row that did not explain it, a row he had removed come back (`decisions-made-workspace-53.md`). Code reading finds none: each part did what it was written to do.
- Architect (2026-11-29): a third round beside the bug hunt (`bug-hunt.md`, the code) and the hunt of a screen (`bug-hunt-areas-11.md`, the look): one screen, one worker, a person's task done on it from start to end.

## Which six questions does it ask?
- Count: does every number, badge and "N new" open exactly that many rows, and is an action in sight that brings it to zero?
- After an action: after delete, read, close, save or approve, did the same fact change everywhere it shows (the bell, the main menu, a dashboard card, the list's head)?
- Decision: is anything on the screen against `workflow/DECISIONS.md`: a part taken away that is back, a decided rule the screen does not keep?
- Parity: where the screen replaced an older one, is everything the old one did reachable here, or dropped by a recorded decision?
- Overlap: do two parts cover each other at 1,440, 1,024 or 390 px, and do two ways to the same thing give the same result?
- State: nothing, one row, many rows; the module switched off; a role that may not see a part.

## How does a walk work?
- The architect names the area in the agent channel: a screen and the tasks a person does on it. A coordinator gives it out like a hunt, inside its places; it is not counted in the round of 30 (`bug-hunt-areas-10.md`).
- The worker seeds what the tasks need, so that every count is above zero, opens the screen on a sandbox (`screen-step-opens-screen.md`) and does each task as the person would, once in each state.
- A fault with one right fix is fixed in the walk's own PR, its failing test first, as a hunt does; the PR's "Screen check" carries the picture before and after, and the body says for each of the six questions what was done and seen.
- A fault whose fix is a choice (where a count belongs, what a part should show, an old feature not carried over) is not fixed: it is asked of the architect in the agent channel with its picture (`architect-asking.md`). The architect decides it or asks the owner by a poll.
- At most eight findings, the most harmful first. It ends at the `ready` label with a note in the channel.

## Which areas were named?
- 2026-11-29, Welcome's new dashboard (`ui/dashboard-v2-overview.md`), four walks:
- `walk-welcome-head`: the greeting's chips and tiles, the brief, the shortcuts, the System Status card, "Next up": each figure against the list it opens, each action against the card after it.
- `walk-welcome-shop`: the shop cards (shop, sales map, operations, orders, offers, currency rates, pipeline), with ECOMMERCE on and off.
- `walk-welcome-work`: the team and work cards (team, My tasks, waiting, week, calendars, Incoming e-mail, Flows, My notes, goals, pins, Assistant), with the Workspace on and off.
- `walk-welcome-site`: the content, visitor and security cards (Search Console, Analytics, content, comments, files, Activity, Online Engagement, firewall, performance) and the edit mode: add, remove, move, Save, Cancel.
- Not a finding there: an old dashboard part with no card on the new one, and the Online Engagement card's last visits. The architect plans both.
- After the plan workspace-notification-places and issue #12514 have landed: the bell with the Workspace list and the main menu's counts.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/workflow/bug-hunt-areas-11.md, docs/memory/workflow/screen-step-opens-screen.md
