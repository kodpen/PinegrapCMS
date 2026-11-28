---
name: architect-no-self-wake
description: The architect session does not wake itself (owner, 2026-11-29): no routine on a clock, a waiter that stays quiet while the queue is empty, no wait on a PR's merge, one wait a PR for its checks
---

## What was said?
- Owner (2026-11-29): "kotanı bitiren şey senin kendi kendine gereksiz uyanman ve kontroller yapman. önceki hiçbir mimar bu şekilde pr takip etmeyi görev edinmemişti."
- Why it costs: each wake reads the session's whole context again, whatever the turn then does.

## What had the session of 2026-11-28 set up?
- An hourly routine "Mimar: waiter backup", against `architect-wake.md` and `agent-wake-backup.md` (the architect has none). It is disabled, not deleted; no session enables it without his word.
- A waiter with `--timeout=3300` as one background command: its exit 3 woke the session every 55 minutes to start it again.
- Background waits on its PRs' merge and on the merge of a worker's fix: each end was a wake.

## How does a cloud architect wait now?
- The waiter runs in a shell loop as one background command with the two-hour limit: `ws_wait.php --requests --timeout=3300` is started again on exit 3 and, after two minutes, on an error; only exit 0 (a request waits) ends the loop.
- So the session wakes on a request, on a message of the person at its window, and once at the two-hour limit to start the loop again. One loop at a time (`agent-channel-wake.md`).
- Not covered: a container restart ends the loop and nothing wakes the session; whoever sees no answer in the channel writes to its window.

## How does its own PR get the `ready` label?
- One background command a PR: it reads the commit's check runs every 45 seconds, sets the label when all are green and ends. That end is the one wake a PR costs, and the turn it starts does nothing else. On a red check no label is set.
- No wait on a merge, its own or another's (`architect-open-prs.md`).

Related: docs/memory/workflow/architect-wake.md, docs/memory/workflow/architect-open-prs.md, docs/memory/workflow/agent-wake-backup.md
