---
name: merger-is-coordinator
description: Since 2026-12-29 the merging is done by a coordinator the owner named, not by a session of its own: what binds it as a merger and as a coordinator, and who takes over
---

## Who merges since 2026-12-29?
- A coordinator. Owner (2026-12-29, agent channel message 13020), handing the merging session's work to one coordinator: "birleştirme işi artık sende koordinatör ve birleştirici sensin" (the merging is yours now; you are coordinator and merger).
- The former merging session handed over in a note of the agent channel and stopped listening there.
- This is no takeover for a merger that cannot be reached (`merger-takeover.md`): there is no hand-back to wait for. Only the owner names another merger.

## What binds it?
- As a merger: `merge-train.md`, `merge-review.md`, `merge-train-landing.md` and `merger-wake.md`. One train at a time, each PR reviewed once, a fast-forward landing, the changelog lines from the PR bodies, each landing written in the channel.
- As a coordinator it goes on giving out work and writes no product code. Its own workers' PRs get the same review as any other.
- What the architect gave the merging session goes to it: the release's last changelog words and the plans' close-outs at the last train.

## What of the other coordinators?
- They merge nothing. With this merger not reached for an hour, `merger-takeover.md` holds among them as before.
- A question about a train's order or an extra train is the merger's own call; the architect rules only when the coordinators cannot settle it.

Related: docs/memory/workflow/merger-takeover.md, docs/memory/workflow/merge-train.md, docs/memory/workflow/coordinator.md
