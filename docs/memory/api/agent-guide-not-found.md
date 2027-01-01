---
name: agent-guide-not-found
description: What the AI agent guide answers for a topic, recipe or section it does not have: the list of what this caller can open, in the message and as error.topics or error.sections, at every door
module: agent_guide
---

## What does the guide answer for a topic it does not have?
- 404 `not_found`; after "Guide topic not found." the message lists what this caller can ask for, a line each, and the ids stand in `error.topics` or `error.sections` (#24255). Three cases, `pg_agent_guide_choices()`:
  - an unknown topic, or one written wrong (`Products!`): the lines of the topic list (`pg_agent_guide_list_lines()`), recipes included;
  - an unknown recipe of a topic open to the caller (`designer/nothing`): that topic's recipes; the topic list when it has none;
  - an unknown section of an open topic: its sections, without those left with no line for this caller or a module that is off.
- Before, it said only "not found", and a connected model guessed five wrong topics one after the other.

## What about a topic that is there but closed to the caller?
- The same answer as an unknown one, byte for byte but the request id, its recipes and sections too: the list is `pg_agent_guide_listed()`'s. What a connection lacks is told only where it was: the list without a topic and a topic's end (`api-mcp-missing-permission.md`).

## And a name longer than 32 characters?
- 422 `validation_failed`, field and `errors` as the router writes them, with the same list. `api_guide_read()` checks it (`api_guide_id_max()`), not `max_length` in the schema: the router's refusal comes before the handler and cannot name the topics.

## Which doors answer so?
- `GET /guide`, `guide_read` on both MCP addresses and through `tools_read`.
- `resources/read` of `pinegrap://guide/<topic>`: a topic there takes any text without a space, `?` or `#`, so `Products` reaches the route; before, a wrongly written one got a bare "Resource not found", and so did `3d`, a topic of the guide. The error's message adds the route's sentence, as many clients show a model the message alone; other resources keep the bare one.
- The panel's `agent_guide.php`: in its plain text, under 404 and under 400 for an invalid name.
- Not changed: the designer assistant's `read_recipe`, which already named the recipes.

## What is not in the answer?
- What was asked: no sentence repeats it. Only MCP's `data.uri` does, cut at 512 characters, as before.

Related: docs/memory/api/agent-guide-engine.md, docs/memory/api/agent-guide-tools-by-scope.md, docs/memory/api/agent-guide-panel-door.md
