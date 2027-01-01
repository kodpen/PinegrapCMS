---
name: site-keeper-agent-plan
description: The Site keeper's plan asked of an application agent over its queue (site_keeper_plan_queue.php): which agent can be the keeper, what is said before it is chosen, the waiting step, a replaced question
---

## Which agent can be the keeper?
- `ws_site_keeper_agent_refusal()`, asked by `ws_site_keeper_assistant_refusal()`: active, marked "Works only on what it is asked", its security test passed (`agent-security-test-engine.md`), and its application's owner on the staff. Each refusal is a sentence on the step "Assistant", with "Settings".
- An MCP server in agent mode stands under "Cannot be chosen now" with its reason.

## What is said before it is chosen?
- Three lines under its card (`ws_keeper_outside_notes()`): what it cannot do, that the site cannot see a change of its model, that its cost is on its own account.
- The ready duties it cannot do (`ws_keeper_outside_ready_not()`) are off on the step "Duties" and named in a line there. A new ready duty is placed in that function, or its test is red. A duty in a person's own words is judged by the plan's check alone.
- `ws_keeper_lists()` offers an agent only the areas and kinds a route of its run gives, never the area Workspace, the site's watchers or an MCP server's tools.

## How is it asked?
- "Continue" writes a request in the agent's queue with no message and no channel, the duties in `ai_state` (`keeper_plan`), as a wake keeps its note; a push door is knocked. No schema.
- Its brief is the question a model assistant gets (`ws_keeper_ask_messages()`); its answer passes the same `ws_keeper_plan_check()` and cut, with the rights the administrator who asked holds at that moment, and is kept as a proposal. Nothing is allowed by it.
- An answer that cannot be read is a 422 and leaves the question open, so the agent can correct it.
- The newest question alone counts. A new one cancels the one that waits; after a day it lapses. An answer to either is 409 `closed` and writes nothing.

## What happens when the server ends the process in the middle of the agent's answer?
- The close of the question, a keeper made for it and the proposal are written in one transaction, so a cut leaves the question open and nothing written; the same answer can be sent again.

## What does the person see?
- The third step waits and looks every 15 seconds; the page can be left. "Back" opens the duties as they were asked. A question that failed or lapsed says why on the step "Duties".

## What does its day count?
- The site cannot count what an agent uses: its day is the setting "tokens a day", and each run counts as its duty's estimate, 45,000 where it has none (`ws_keeper_spent()`).
- While it is the keeper its mark "Works only on what it is asked" cannot be turned off (`ws_agent_asked_only_kept()`).
- Its runs read nothing yet: the reads of a keeper's job over the API come with the step after this one (`site-keeper-gate.md`).

## What was tried?
- On a sandbox in a browser with the agent played over HTTP (confirmed 1, 2026-12-27): an unreadable answer, a replaced question answered, a plan that asked for a deletion, contacts, tasks and alerts (all left out with a note), answered twice, given up with a reason.

Tests: `tests/site_keeper_plan_queue_test.php`.

Related: docs/memory/workspace/agent-asked-only.md, docs/memory/workspace/site-keeper-plan-question.md
