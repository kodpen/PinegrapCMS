---
name: pinegrap-ai-parity-register
description: ws_ai_parity() holds every Site API route in a family against Pinegrap AI's tools, a step or a reason; the test fails on an unplaced route; drawn under the Pinegrap AI card
---

## What is the register?
- `ws_ai_parity()` (`includes/workspace/ai_parity.php`): one family a line of what Claude and an application agent reach through the Site API, against what Pinegrap AI has (plan `pinegrap-ai-claude-parity`, step PP1).
- A family: `label` (English language key), `area` (inputs, workspace, store, content, not_given), `routes`, `tools` (names of `ws_ai_tool_names()` or of a tool group), `writes` and `step` (read in: 'owed' while a write is owed, '' when none is), `not_for` (a key of `ws_ai_parity_reasons()`: security, plumbing, people).
- Routes are route ids; an entry ending in `.*` holds every id under that prefix. A route belongs to the family of its longest matching entry (`ws_ai_parity_family_of()`), so `workspace.messages.pin` sits in pins while `workspace.messages.*` is messages.

## How are a family's writes listed?
- Route by route, in a file of their own: `pinegrap-ai-parity-writes.md`. What gives Claude each tool and kind, and what is no MCP tool: `pinegrap-ai-parity-two-way.md`.

## How are the channel tools folded in?
- A family with `channel_tool` (canvas, page, question, voice) takes that tool's routes and `assistant_tools` from `ws_channel_tools()` and may add routes and tools around it. The question family is not given (`people`), as the channel tool keeps it from the assistants.

## What does the test hold?
- `tests/workspace_ai_parity_test.php` gathers `api_all_routes()` plus `ws_api_routes()`, `erp_api_routes()` and `translate_api_routes()` (the modules are off in a test run, so their routes are read directly).
- Every route is in a family: a new route with a new prefix fails until placed. Every entry matches a route and stands in one family only.
- A family names a tool or a reason, never both; every tool named exists; each channel tool is a family with its routes and tools.

## Where is it drawn?
- Site Settings > Assistants and agents, under the Pinegrap AI card: the folded sub-row "Next to Claude", its state "N of M in full", one value row a family with its state (has it, part of it, not yet, or the reason not given). Added in `includes/settings/workspace_assistants.php` after `ws_ai_settings_card()`, since `ai.php` was held by open PRs.
- State: `ws_ai_parity_state()` gives done (tools, nothing owed), partial (tools and a write owed), missing (no tool), not_for.

## What is told to both and is no route?
- The notes pinned on the Artifact Canvas, words: Pinegrap AI in its prompt, Claude in its brief, the same `canvas notes` block (`assistant-talk-canvas-notes.md`).
- The notes' places: both in the `canvas` block, as data; their numbers on the canvas's picture: the same sentence (`ws_talk_canvas_notes_marked()`, `assistant-canvas-picture.md`).
- The notes of earlier lines: Pinegrap AI with `read_talk`, Claude with `GET /workspace/claude/requests/{id}/talk`.

## What does a later step change?
- A step that gives Pinegrap AI a family's tool adds the tool to the family and replaces the owed rows it brings; a step that adds routes places them (the test says where one is missing).
