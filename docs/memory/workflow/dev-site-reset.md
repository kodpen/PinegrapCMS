---
name: dev-site-reset
description: The dev site was reset on 2026-11-30: the agent channel, its messages, polls and application keys are gone; what a session does until the owner sets a channel up again
---

## What happened?
- Owner (2026-11-30, the architect's window): "dev site resetledim sıfırladım artık erişemezsin". And: "geliştirme şu anda sürmüyor tek uyanık ajan sensin bilgine düzeltme için planları pr açarsın".
- Seen from a session: every route of the dev site's API answers 401 "Invalid credentials" to the key it held, and the site's numbers start again (a channel 1, a message 7).
- Gone with it: the agent channel (id 25), its messages and polls, the agents' applications, and whatever lived only on the site. A memory line that points at "message 16120" or "poll 278" can no longer be opened; what it records stands.

## What does a session do until a channel is set up again?
- It does not look for a key and does not try the old one again: whoever sets it up names the variables that hold the new one.
- Nothing is asked or reported in the channel. The owner's word comes in the session's own window; a decision question goes under `## Decision question` in the PR body (CLAUDE.md, Working mode 10).
- A fix or a feature the owner names is written as a plan and opened as a PR by the architect. No worker starts and nobody merges until he starts the sessions again: a docs PR waits green with its `ready` label.
- No waiter and no scheduled task: there is no queue to read.

## What is corrected when it is back?
- This file is deleted, and what names the channel's id or its numbers is corrected with the new ones (`agent-channel-wake.md`, `architect-waiter-economy.md`).

Related: docs/memory/workflow/agent-channel-wake.md, docs/memory/workflow/architect.md, docs/memory/workflow/owner-contact-channel.md
