---
name: coordinator-limits
description: Coordinator rules: model and effort, the limit guard, a new worker for a decided draft, the session depth limit of 8, archiving done workers and old coordinators
---

## Why?
- At 21:37 on 2026-10-27 one account hit its 5-hour usage limit: a worker failed 15 seconds after its start and a running session lost its sub-agent. Two coordinators, their workers, the architect and the merging session shared that account's quota, each counting only its own workers.
- Workers waited hours for a decision (one 9.5 hours), paying their whole context on every check-in; a worker with an open decision question now ends its session (`session-lifecycle.md`), so the decision must reach a new session.

## Which limit guard?
- Before starting a worker the coordinator calls `get_session` on itself and reads `rate_limit_info`: a refused status (`rejected`) means no new worker until `resetsAt`, since a session started then fails. A warning (`allowed_warning`) changes nothing. A session of its account that fails within a minute of its start is read as a limit hit: no new worker for 10 minutes, the owner told once.
- Owner (2026-12-28): a coordinator's auto-compact window is 250k from its start (`/autocompact 250k`, typed in its session). One started at 400k reached the 5-hour limit 30% sooner than another with the same number of workers.
- How many workers: `coordinator-workers.md`. Starts are staggered: at most one new worker a minute. The architect starts no sub-agents.

## Which model and effort?
- A coordinator runs on Opus 5.6 at xhigh effort with Ultracode on; a worker runs on Opus 5.6 at high effort. Owner: the coordinators 2026-12-21 (agent channel message 4997), the workers 2026-12-22 (poll 340, "İşçiler de Opus 5.6"; not chosen: workers stay on 5.5, only template workers on 5.6); efforts and Ultracode 2026-11-02.
- A coordinator starts every worker with `create_session` and Opus 5.6 as its `model`; the call takes no effort, and a session it starts opens at high (tried 2026-11-02), so nothing more is set. A coordinator's own xhigh and Ultracode are set by the owner when opening it.
- Every `create_session` (a worker) passes `source_url` `https://github.com/kodpen/PinegrapCMS` and `source_revision` `development`, else the session has no repository.

## Which draft PR gets a new worker?
- A draft PR whose `Decision: channel message <id>` the architect has answered in the agent channel, and whose session has ended: a new worker (`create_session`) for that branch, with the answer as the brief; the new session continues the branch, notes "decided in channel message N" in the PR body and marks it ready when CI is green.
- The 30-minute check finds it by listing the drafts whose body has a `Decision:` line or a `## Decision question` section and looking for the architect's answer in the channel; no polling of sessions.

## What happens at session depth 8?
- A session started by another session is one step deeper in the lineage (`get_session`, `lineage.depth`, limit 8). At depth 8 it can start no session and set no schedule (`create_session`, `send_later` and `create_trigger` are refused), and no setting raises the limit: the eighteenth hand-over by `create_session` reached it on 2026-11-02 (#5412). Below 8 nothing is limited. Coordinators no longer hand over (auto-compact, `coordinator.md`), so the lineage stops growing.

## Which sessions does it archive?
- At each check-in, every idle worker whose work is done, its own or handed over to it: its PR merged or closed and no next draft (`archive_session`). A worker whose PR still waits for its merge is kept.
- A coordinator archives any older coordinator of the account still open (`list_sessions` `mine`).

Related: docs/memory/workflow/coordinator.md, docs/memory/workflow/session-lifecycle.md, docs/memory/workflow/architect.md
