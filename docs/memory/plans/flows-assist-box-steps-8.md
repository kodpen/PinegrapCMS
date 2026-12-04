---
name: flows-assist-box-steps-8
description: Plan flows-assist-box, steps AB21 (a job's scope on the external API and MCP server), AB22 (Claude), AB23 (app agents, MCP agents) and AB24 (second assistant, second pair of eyes)
---

## What do the four steps keep?
- Owner (2026-12-03, `flows-assist-box-rules.md`): an outside assistant writes inside a job as far as the box's permission goes. What leaves the site to it follows the site's `outside` setting (AB11).
- The picture of all four is `assistants`; each draws its own group of the list. An assistant that cannot be called in the report channel is listed dimmed with the reason beside it.

## What does AB21 build?
- No screen. Read first: the `api/` README, `workspace/workspace-flows-assist-jobs.md`.
- A job token: HMAC of the job's id and the application's id with the site's secret, valid while the job is queued, running or waiting. Handed to an outside assistant with its job.
- A request to the external API or the site's MCP server that carries it (header `X-Pinegrap-Job`, MCP argument `job`) is the job's: every read and write goes through `ws_assist_gate()` with the run's actor; a write becomes a change of the job (proposed or applied by the gate's answer) and a line of its log; less than needed answers 403 with "Outside its permission".
- A request without the token is as today. Tests: token made, checked, ended with the job; a write at each gate answer.

## What does AB22 build?
- Picture: `assistants` (the group "Claude", "routine · ready"). Read first: `workspace/claude-not-channel-agent.md`, `workspace/workspace-claude-bootstrap.md`.
- `assistant` value `claude`, offered while the site's Claude connection is set up; otherwise dimmed with "Set up Claude in Site Settings".
- The job is handed over as the bootstrap describes for a routine: instruction, memory, the list's records and the job token. Claude works through the site's MCP server (AB21) and ends the job with `answer` or `fail`; no answer inside the time limit ends it "Left unfinished".
- Tests: the hand-over's content (marked data, `outside` applied). Sandbox: a stub in Claude's place.

## What does AB23 build?
- Picture: `assistants` (the groups "App agents", "MCP agents"). Read first: `workspace/agent-registry.md`, `workspace/workspace-agent-preamble.md`.
- `agent:<id>`: an app agent of the registry, shown with its tier and state ("tier 2 · on", "tier 1 · asleep"); the job goes to its request queue with the job token. A job never does more than the lower of the agent's tier and the box's permission.
- `mcp:<server id>`: an MCP server in agent mode; the job is sent as one request with its preamble, its answer read as the job's.
- Tests: the lower of tier and permission; an asleep agent's reason. Sandbox: a stub agent taking a job.

## What does AB24 build?
- Pictures: `assistants` ("If it does not answer", "Second pair of eyes"), `limits` (the row "Second pair of eyes"), `card-second`.
- "If it does not answer": a second assistant and "after 15 minutes" (`fallback` {assistant, after}). The job goes on from the record it stopped at with the second; card and record name both ("The job passed from Pinegrap AI to <name> at 09:15").
- "Second pair of eyes" (`second` {assistant}; "None" by default), set on the Limits tab and shown on the Job tab: before a proposal reaches a person, the second assistant gets the record, the proposal and the instruction, and answers suitable or not with a reason. The row reads "Second pair of eyes: suitable" or "not suitable · <reason>" with the pill "Set aside"; a row set aside is decided by a person only and is never applied at once or by the time's end.
- The second assistant has read tools only. Its tokens count in the job's budget.
- Tests: the hand-over point; a row set aside under "Applies". Sandbox: two stub assistants.
