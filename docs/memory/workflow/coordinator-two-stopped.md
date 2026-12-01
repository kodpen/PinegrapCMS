---
name: coordinator-two-stopped
description: Coordinator 2 (@koor2) starts no new worker since 2026-12-01; Coordinator 1 (@koor1) alone gives out plan steps, bug issues and hunts
---

## Which coordinators give out work?
- Coordinator 1 (`@koor1`) alone, since 2026-12-01: plan steps, open `bug` issues and bug hunts, inside its 10 places and the queue limit.
- Coordinator 2 (`@koor2`) starts no new worker: no hunt, no plan step, no bug issue. Its running workers finish and mark their PRs ready; when the last has ended it says so once in the agent channel and stops.
- Owner (2026-12-01, agent channel message 247): "koordinatör 2 artık çalışmayacak elindeki bug huntlar bitince yenisini almasın. koordinatör 1 devam etsin".
- It replaces the split of plans between the two of the same day (the architect's, never written to memory): every plan is Coordinator 1's.

## What does a session do with it?
- A decision question from a worker of either coordinator still goes to the architect in the channel.
- Nobody wakes `@koor2` with new work; a bug issue it had set aside for itself and not started is Coordinator 1's.
- It is taken back only by the owner's word in the channel; this file is then deleted.

Related: docs/memory/workflow/coordinator.md, docs/memory/workflow/coordinator-limits.md
