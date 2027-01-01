---
name: assistants-waited-for-at-once
description: At most three web requests wait for Pinegrap AI, a model assistant or an MCP agent at a time (WS_RUN_SLOTS, run_lock.php), so a small host's five PHP workers are never all taken; what happens past it
---

## Why is there a limit?
- Each run keeps a PHP worker waiting for somebody else's machine: an MCP agent 45 s, a model call up to 500 s. Pinegrap AI runs once for the whole site, each model assistant once, an MCP agent once for each waiting message with no limit.
- Measured on nginx and PHP-FPM with five workers (2027-01-01, #24263): six people ask a slow MCP agent in one channel. Five requests took all five workers and a visitor's home page waited 24.7 s. With the limit the slowest home page was 50 ms, and all six were sent, three and then three.

## How does it work?
- `ws_run_slot_take()` / `ws_run_slot_leave()` in `includes/workspace/run_lock.php`: a file lock on one of `data/assistant_talk/run-slot-1..3.lock`. A process holds one place however deep it asks; the lock goes with the process.
- Taken before a request is claimed in `ws_ai_kick()`, `ws_model_agent_run()`, `ws_mcp_agent_kick()` and the MCP part of `ws_assist_agents_kick()`. Past it the answer is `busy`, the request stays `queued` and the screen's next kick (4 s) or the general job takes it.
- The command line needs no place: `job.php` from a crontab is no web worker. Called over the web it counts.
- Where the folder cannot be written or the disk knows no locks, nobody is held back.

## What happens to a pressed AI button ("Write with AI", a banner, a site plan)?
- It counts among the same three places (#24273). With no place left it is refused at once, before the day's allowance is counted, with a sentence that says to try again in a moment.

## Why three?
- The number of workers cannot be read on every host. Three of the usual five leave two, which was enough for the shop beside ten open panels.

## What is not under it?
- The short answer under a line written while the assistant works (20 s at most).

Tests: `tests/open_screens_few_workers_test.php`.

Related: docs/memory/workspace/assistant-that-answers.md, docs/memory/workspace/workspace-ai-call-timeout.md, docs/memory/platform/open-screens-few-workers-hunt.md
