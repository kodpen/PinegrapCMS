---
name: agent-asked-only
description: The mark "Works only on what it is asked" of an application's agent: what its key reaches with a request's number and without, one private channel a wake, whose rights, where it is kept
---

## What does the mark do?
- Architect (2026-12-27): an agent that works on a request reaches what the request may reach, as Claude does (assistant-claude-asker-right.md, assistant-claude-wider-place.md). On for an application agent added from now on (`ws_agents_settings_write()`), off for one that was there; an application that is no agent has no switch and is not touched.
- `ws_api_asked_key()` (`api_claude.php`) names the caller: `claude`, `agent:<id>` for a marked agent, '' for others. New narrowing asks it, not `ws_api_is_claude()`; Claude's own switch on a channel is `ws_api_asked_in_channel()`.
- A paused agent's key is held too, or pausing it would open what the mark closes.

## What is reached without a number or a job's token?
- The agent's own routes (`/workspace/agent-*`: instructions, the queue, claim, brief, answer, fail, progress, door, wakes), `/meta` and, in the Workspace, what everybody in the team reads. Records of the site: 403 `request_needed`, in one sentence that names the switch. The general memory is read without a number and written only with one, as Claude's key does (assistant-claude-wider-place.md).
- With the number: the request's place. Records of the site are read with the rows both the person who asked and the application's owner see (`ws_api_asked_reader()`): staff see every row, so the other one's are it; of two people who are neither, the read is refused. Never written: 403 `proposal_only`, a change is proposed.

- A live page is made for a request and names the message it answers (`ws_api_asked_page_stop()`); a scheduled run has none to name. A share link is taken back by the application that made it, as any application's.

## What does a scheduled wake reach?
- Architect (2026-12-27): one private channel a run. The first one it names, of those the agent is allowed in, becomes the request's own channel until it is closed (`ws_api_asked_run_place()` writes `ws_ai_requests.channel_id` once, by a conditional UPDATE; a rehearsal keeps nothing). Another is 403 `one_private_channel`: a wake of its own serves it. Before it names one: what everybody reads.
- Architect (2026-12-27): whoever set the wake reads the channel too, asked at each call of the run, its brief, claim and answer as well (`ws_api_asked_setter_stop()`, 403 `wake_setter`): one who has left stops the run, and the request is closed with that reason. The Agents card says it when such a schedule is saved, without naming the channel.
- A wake set in a channel (`/wake`, the channel's wake route) has that channel from the start.
- The person who asked is who set the wake: kept with the channel in the `config_text` row `ws_agent_wake_origin_<id>` (`<person>:<channel>`) and in the request's state as `by`. A wake the agent set itself has none and goes by the owner's reach alone. One function decides: `ws_api_asked_asker()`.

## Where is it kept and turned?
- `config_text` row `ws_agent_asked_only_<agent id>` = 1, gone when off or when the agent is deleted. The switch is on the application's AI agent tab and in New application's "Agent in a channel"; an administrator turns it, turning it off is a Site Log line. The same switch stands in the agent's permission window (Site Settings › Assistants and agents › Permissions), and System Status names those without it (claude-key-reach.md).
- `ws_agent_asked_only_kept($agent)` is the one place that can refuse turning it off, with its reason; today it never does.
- The brief tells a marked agent to send `request=<id>` and which channel the run works in (`ws_agent_asked_brief_lines()`).

Tests: `tests/workspace_agent_asked_test.php`.
