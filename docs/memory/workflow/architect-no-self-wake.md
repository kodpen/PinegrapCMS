---
name: architect-no-self-wake
description: The architect session does not wake itself (owner, 2026-11-29): no routine on a clock, a waiter that ends only when the agent is named, no wait on a PR's merge, one wait a PR for its checks
---

## What was said?
- Owner (2026-11-29): "kotanı bitiren şey senin kendi kendine gereksiz uyanman ve kontroller yapman. önceki hiçbir mimar bu şekilde pr takip etmeyi görev edinmemişti."
- Why it costs: each wake reads the session's whole context again, whatever the turn then does.

## What had the session of 2026-11-28 set up?
- An hourly routine "Mimar: waiter backup", against `architect-wake.md` and `agent-wake-backup.md` (the architect has none). It is disabled, not deleted; no session enables it without his word.
- A waiter as one background command: each exit 3 at its timeout (`agent-channel-request-wait.md`) woke the session to start it again.
- Background waits on its PRs' merge and on the merge of a worker's fix: each end was a wake.

## How does a cloud architect wait now?
- Owner (2026-11-29, later that day): "artık daha tasarruflu moda geç kanaldan anılmayınca uyanma, kanal yoklama aralıklarını da aç."
- The waiter asks the request queue every 300 seconds and ends only for a queued request whose message names the agent as the site's own rule reads it (`ws_agent_wake_matches()`: `@mimar`, `<@app:ID>`, `@herkes` / `@everyone`). An answer under its message, a poll's answer and a scheduled wake stay queued and are served at the next naming; the site cancels a request nobody took within a day.
- It ends by itself at the request waiters' timeout (`agent-channel-request-wait.md`) and the session starts it again in a turn that does nothing else: `architect-waiter-economy.md` has the measured figures behind it and the exit codes.
- So the session wakes when it is named, on a message of the person at its window, and for that restart. One waiter at a time (`agent-channel-wake.md`).
- Not covered: a container restart ends the waiter and nothing wakes the session; whoever sees no answer in the channel writes to its window.

## How does its own PR get the `ready` label?
- One background command a PR: it reads the commit's check runs every 45 seconds, sets the label when all are green and ends. That end is the one wake a PR costs, and the turn it starts does nothing else. On a red check no label is set.
- No wait on a merge, its own or another's (`architect-open-prs.md`).

Related: docs/memory/workflow/architect-waiter-economy.md, docs/memory/workflow/architect-wake.md, docs/memory/workflow/architect-open-prs.md, docs/memory/workflow/agent-wake-backup.md
