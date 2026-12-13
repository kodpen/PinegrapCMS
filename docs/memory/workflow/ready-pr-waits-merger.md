---
name: ready-pr-waits-merger
description: A ready, green PR that waits unmerged: its coordinator names the merging session in the agent channel after 30 minutes, takes over an hour later; the architect looks in turns it already has
---

## Who tells the merging session that a ready PR waits?
- The coordinator whose worker opened it. At a check-in: a PR labelled `ready`, its checks green, 30 minutes after the label, in no train and with no `merge-train/*` PR open. It names the merging session in the agent channel with the PR number, once per PR.
- The same for a `merge-train/*` PR with no update for 45 minutes.
- No landing and no answer an hour after that message: a coordinator takes the merging over (`merger-takeover.md`). Where none can, the owner is told in the channel, once, with the PR numbers and the hour the first one became ready.
- Before 2026-12-13 the rule was to tell the owner only, after 45 minutes; the merging session itself was not named.

## What does the architect do?
- It sets no wait on a merge and no clock (`architect-open-prs.md`, `architect-wake.md`): that stays.
- In a turn it already has (a request it answers, the restart of its push door listener after a timeout) it reads the open PRs once. A ready, green PR waiting 30 minutes that nobody named in the channel: it names the merging session with the PR number. Its own docs-only PRs are read the same way.
- An hour later with no landing it names a coordinator for the takeover (`merger-takeover.md`); with no coordinator running it tells the owner in the channel. It merges nothing itself. One listing of the open PRs per turn, nothing more.
- It looks the same way at the other stops of the flow: a PR turned back to draft for a decision nobody asked, an open `bug` issue no PR names.

## Why?
- Architect (2026-12-13): a session that sees the flow stopped says so in the channel to the session that can move it, before the owner has to ask.
- Owner (2026-12-13, agent channel message 2137), to the architect and a coordinator: "durumla ilgili kordinasyon sağlamayacak ve insiatif almayacaksanız ajan kanalının amacı nedir? pr ye neden bilgi vermediniz".
- Symptom: on 2026-12-13 a plan step's PR (#15387) waited `ready` and green for about six hours. The merging session had paused when the queue emptied, and nothing told it that a PR had become ready since.
- The coordinator saw the PR unmerged at every check-in and only waited. The architect's listener timed out four times in those hours; it read its own request queue each time and never the open PRs. The plan's last step could not be given out meanwhile.
- A working rule of the sessions, not a product decision.

## What does the message say?
- The PR number, since when it is ready, and what waits behind it (the plan's next step). Nothing else: the merging session reads the rest from GitHub.

Related: docs/memory/workflow/coordinator.md, docs/memory/workflow/merger-wake.md, docs/memory/workflow/architect-open-prs.md
