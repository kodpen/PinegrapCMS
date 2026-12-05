---
name: flows-assist-box-steps-10
description: Plan flows-assist-box, the assistants arm: AB22 (Claude), AB23 (app agents, MCP agents), AB24 (second assistant) in their order, beside the two other arms, and what the arm may touch
---

## Which steps?
- AB22 (M) `free` Claude as the assistant.
- AB23 (M) `free` App agents and MCP agents as the assistant.
- AB24 (M) `free` A second assistant when the first does not answer; a second pair of eyes.

## Who builds it, in which order?
- One after the other, each waits for the one before it. The arm runs beside the areas arm (`flows-assist-box.md`) and the job tab arm (`flows-assist-box-steps-11.md`). This plan's holder marks lines `free`.
- What each builds: `flows-assist-box-steps-8.md`. The PR title stays `[plan:flows-assist-box] AB<n> — <topic>`.

## What may the arm touch?
- Its code stands in its own modules and in the API layer, as AB21's did (#13776).
- In `includes/workspace/assist_jobs.php` it adds only new functions of its own: the bodies of `ws_assist_gate()`, `ws_assist_tools()` and `ws_assist_tool_run()` belong to the areas arm.
- A step that needs a change inside one of those, or a function of that file another arm's open PR changes, stops and asks the architect in the agent channel, naming the function.
- `git merge-tree --write-tree <its branch> <the head of each open PR of the other arms>` merges clean; the PR's body names those PRs.

## Why an arm of its own?
- Architect (2026-12-05, agent channel messages 713 and 725): who the assistant is (Claude, an app agent, an MCP agent, a second one) is decided where a job is handed over, apart from the areas and the tools a job may use, so the two do not meet in a function.
