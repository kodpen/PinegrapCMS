---
name: workspace-flows-assist-claude-end
description: How a Claude job of the "Complete with an assistant" box ends (answer, fail, left unfinished), who writes its card, what the sandbox run of AB22 showed
---

## How does a Claude job end?
- `answer`: text only (`ws_assist_claude_answer_refusal()`: no tasks, changes or `no_answer`, 422); the request is answered with the card as its reply, in one transaction with what its tools proposed, and `ws_assist_answered()` moves the job on, logging only the changes this answer brought (the route logged its own). Cut half way: `assist-job-answer-cut.md`.
- `fail`: `ws_ai_finish_fail()`, nothing posted in the channel; the card shows it.
- Not answered: Claude's watchdog (15 min silent, or a day queued) and the hourly look past the job's Longest time log `stopped` (time), so the job ends "Left unfinished" (`partial`), never `failed`. A further request (an answer on the card, a reply) or a review that times out logs no `stopped`: it fails alone and the job keeps its outcome (`ws_assist_claude_unfinished()`). A Pinegrap AI day used up never stops Claude's job (`ws_assist_request_failed()` reads the quota for `agent = 'ai'` only).

## Who writes the card?
- `ws_assist_card_writer()` hands Claude's job to `ws_assist_claude_card_writer()`: Claude's application, through its owner or the person the flow runs for. The job record names it "Claude".

## What was tried?
- Sandbox (AB22): a published flow's box with Claude, the routine's calls made by hand with Claude's key (list, claim, brief, a page read and a change with the token, answer): one `proposed` line, the job waiting; `fail`: job and box failed, nothing posted; a stale claim through the watchdog: `done / partial`. No live claude.ai routine ran a job.

Related: docs/memory/workspace/workspace-flows-assist-claude.md
