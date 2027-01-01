---
name: site-keeper-plan-question
description: How the Site keeper's assistant is asked for its plan (site_keeper_plan_ask.php), who answers, what the question may hold, and what a changed plan asks a person again (site_keeper_plan_difference.php)
---

## Who is asked, and how?
- `ws_keeper_ask()`: one call without tools, JSON alone, only for an administrator. Pinegrap AI, or a model assistant through `ws_model_run_as()`. An application agent is asked over its queue (`site-keeper-agent-plan.md`); Claude and MCP agents are refused.
- The way is that of `scheduled_draft.php`: lists, messages, parse, check. Then the plan is cut to the person (`ws_keeper_holder()`) and laid against the share. Nothing is written.
- One text a duty, each with a key: at most 30 characters (`WS_KEEPER_KEY_MAX`; its flow's box is "d_" and the key), kept over a changed text, random for a new duty and never used again; the answer names a duty by its number, never by its text.

## What may the question hold?
- The administrator's texts, inside JSON, and names the site's staff gave: forms, folders, channels, MCP servers. Never a visitor's text, a record, or an MCP tool's description: of a tool only a plain name goes.
- `ws_keeper_lists()`: an area is offered no higher than the site's ceiling and only where the assistant reads a kind of it.

## What does the card say of a duty that asks for much?
- `ws_keeper_allow_tokens_said()`, from the day's share as it is when the page opens: one run over the whole share does not begin by itself; one of the whole share begins only on a day with nothing used.
- Where the duty reads addresses and a run may come to its most: the last ones are not checked where the tokens do not reach, and nothing of them is published.

## What does a person hold?
- Their own rights, whoever the lists were read for. A role whose right is asked record by record (the user role) holds no area at a change, as a plan is allowed as a whole.

## What is asked again?
- `ws_keeper_plan_difference()`: another assistant, a report address, another report channel, a new duty, a changed text, a higher level, a wider narrowing, publishing, web search, a tier 3 name, a kind to read, an address, an MCP tool that is new or whose definition changed, a new wake.
- Not asked: a lower level, a rarer wake (`ws_keeper_wake_covers()`: a weekday of an allowed daily wake, a longer step), a removed duty or one it cannot do. Another hour of the day is a new wake.

## Who judges the report channel?
- `report_channel` of the plan is what was allowed, `report.channel_id` of the keeper's row what is used. The step that stores the permission calls `ws_site_keeper_channel_refusal()` with the administrator and writes both in one write; `ws_keeper_ask()` does not judge it.

## What was tried?
- Against a stand-in provider on a sandbox (confirmed 1, 2026-12-27): a good answer, nonsense, 3,000 duties, a wrong shape, a cut answer, a provider that is down, and one asking for roles, settings, deletions, inside addresses and its own rights: the last left one proposal area, one reading and the area its words asked for. A real provider was not tried.

## Tests
- `tests/site_keeper_plan_ask_test.php`.

Related: docs/memory/workspace/site-keeper-plan.md, docs/memory/workspace/workspace-scheduled-draft-ai.md
