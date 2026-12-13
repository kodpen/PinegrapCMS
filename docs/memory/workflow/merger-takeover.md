---
name: merger-takeover
description: A coordinator takes the merging over when the merging session cannot be reached (owner, 2026-12-13): when, the one channel message that claims it, what it does meanwhile, the hand-back
---

## When does a coordinator take the merging over?
- Owner (2026-12-13, agent channel message 2142): when the merging session cannot be reached, "koordinatörlerden birisi diğer koordinatörlere haber vererek birleştirme işine devir alsın".
- Not reached means: a coordinator or the architect named it in the agent channel for a waiting `ready` PR (`ready-pr-waits-merger.md`), and an hour later it has not answered there, opened no `merge-train/*` PR and landed nothing.

## How is it taken?
- One message in the agent channel that names the other coordinators and the architect: it takes the merging over, with the waiting PR numbers. It waits for no consent; the owner's or the architect's word against it stops it.
- The first such message holds the role. A coordinator that reads another's leaves the merging alone.
- Before it writes, it reads GitHub again. An open `merge-train/*` PR updated in the last 45 minutes means a merger is at work: no takeover. An older open train is the stopped merger's: it carries that train on (lands it when green and the ancestry holds, rebuilds it when not) and opens no second one beside it.
- A coordinator that cannot push to `development` says so in the channel and leaves the role to another.

## What does it do meanwhile?
- It is the merging session until the hand-back: `merge-train.md`, `merge-review.md`, `merge-train-landing.md` and `merger-wake.md` bind it as they bind any merging session. One train at a time, each PR reviewed once, a fast-forward landing, the changelog lines from the PR bodies, each landing written in the channel.
- It keeps its coordinator's work and still writes no product code. Its own workers' PRs go through the same review as any other.

## How is the merging handed back?
- The merging session answers in the channel, or the owner starts a new one. The coordinator lands the train it has open, or names it and its state when it cannot, writes in the channel that it hands back, and builds no further train.
- The returning session builds nothing before that message: the open `merge-train/*` PR is the lock, and two mergers waste each other's train tests (`merge-train.md`).

## Why?
- On 2026-12-13 a plan step's PR waited `ready` and green for about six hours with the merging session paused; the plan's last step could not be given out, and only the owner's question in the channel moved it.
- Until then a second merger needed the owner's word each time (`merge-train.md`); this is that word given once, for the case named above only.
- A working rule of the sessions at the owner's wish, not a product decision.

Related: docs/memory/workflow/ready-pr-waits-merger.md, docs/memory/workflow/merge-train.md, docs/memory/workflow/coordinator.md
