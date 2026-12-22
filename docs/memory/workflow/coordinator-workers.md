---
name: coordinator-workers
description: How many workers a coordinator keeps: 20 working (since 2026-12-22; 12, 10 and 8 before); a ready PR or a session waiting on someone else does not count; when fewer; no count from the quota
---

## Why a fixed number?
- From 2026-10-31 to 2026-11-07 the count followed the 5-hour quota (3 to 6, 4 to 8, then 4 to 10 retuned each hour from the sessions' cost). It was misread: on 2026-11-07 a coordinator counted the 8 sessions it took over as full, two of them waiting since 22:39 the day before for the PR owner's review, so 6 worked and none was started.
- A fixed number needs nothing read from the quota each hour. It was 8 from 2026-11-07, when the two coordinators running then fitted the queue limit: 2 × 8 of the 25 places.

## How many?
- Each coordinator keeps 20 workers working. Nothing is read from the quota to raise or lower it.
- Owner (2026-12-22, agent channel message 5182), to everyone: "işçi sınırı 20 ve ready pr sınırı 80 ve kordineli ilerleme kuralları aynı".
- It was 12 from 2026-12-21 (agent channel message 4987, as a second coordinator joined: "koordinatörlerin işçi sınırı 12 şer") and 10 from 2026-11-29 ("koordinatör işçi sınırı 10 olsun", said of a day he found slow). The queue limit (`queue-limit.md`) stays and still stops a start, whatever the count.

## What counts as a worker?
- A session working on its step, from its start until it marks its PR ready; a fix the merging session asks for later is worked as a short new start.
- Not counted (2026-11-20): a ready PR waiting for a train or its merge, and a session that waits on someone else and produces nothing, such as the owner's review or a decision (`session-lifecycle.md`). Its place gets a new worker on a free step at once.
- Symptom it fixed: on 2026-11-20 a coordinator counted two ready PRs as its workers and started none, and another counted chat windows; places stood empty while steps were free.

## When fewer than 12?
- Only while the queue limit (CLAUDE.md, Working mode 8), a lack of free steps or the limit guard (`coordinator-limits.md`) stops a start.
- Running workers are never stopped to keep the count; starts are staggered, at most one a minute.

Related: docs/memory/workflow/coordinator.md, docs/memory/workflow/coordinator-limits.md, docs/memory/workflow/coordinators-running.md
