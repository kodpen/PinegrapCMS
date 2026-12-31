---
name: workspace-app-handles
description: How an application tag <@app:N> is drawn (Claude's link @Claude, Pinegrap AI's @ai, any other app a handle from its own name) and which apps the @ picker offers per channel
---

## What does a tag read as?
- `ws_refs_resolve()` (refs.php) reads every tagged application's `api_apps` row in one query and asks `ws_app_tag()` (app_handles.php).
- The application linked as Claude (`ws_claude_config()['app_id']`) reads "@Claude", Pinegrap AI's (`ws_ai_config()['app_id']`) "@ai", Pinegrap AI first when both point at one. They keep that name while the link points at them, even switched off or with their row deleted.
- A registry agent's application reads as the agent: its own `@handle`, the agent's name as meta, icon `bi-robot`, also one switched off (`ws_agent_tags_drawn()`, agent-shown.md).
- With no row (deleted) it reads "@app-N" (below). Any other application reads "@<handle>" from its own name, the name as meta, icon `bi-plug`. Before this every such tag read "@Claude", in the panel and in the `text` of `workspace.app.mentioned`.
- `ws_app_tag()` asks in that order: Pinegrap AI, Claude, a registry agent, a deleted row, the handle from the name.

## How is the handle made?
- `ws_app_handle($name, $app_id, $taken)`: accented Latin letters folded (`pg_transliterate_to_ascii()`), lower case, any other run of characters one dash, starts with a letter, cut to 32, no dash or underscore at either end: the shape `ws_mcp_alias_shape_problem()` accepts.
- Never one of `ws_mcp_reserved_aliases()` (so an app named "Claude" that is not linked reads "@app-N") nor an MCP server's alias (`$taken`, read only when such an app is drawn). Otherwise, or when the name gives fewer than 2 characters, `app-<id>`.
- A registry agent's handle is its own, unique and never a person's user name (`ws_agent_handle_problem()`, agent-registry.md). Two outside applications not in the registry with one name share a handle: the token says which one.

## What do a deleted and a former application read as?
- No row: "@app-N", meta "Deleted record", `known` false, `gone` true, like any tag whose record is gone.
- An application Claude used before the link moved: no history of the link is kept, so its old tags read as that application itself ("@claude-routine"), or "@app-N" when its name is a reserved word.

## Which applications does the @ picker offer?
- Per channel, `ws_channel_detail()` sets `apps` from `ws_channel_app_picker()`: the registry agents it allows, then the applications a mention there reaches, by the rule the sending itself asks ([[app-mention-one-rule]]).
- Claude's and Pinegrap AI's applications are left out: they have their own entries. Each entry is drawn with `ws_app_tag()` with the registry agents (`ws_agent_tags()`): label and shown `@handle`, meta, icon, token `<@app:N>`, so the picked text is the tag as it reads. A registry agent's application reached through its own subscription is offered as the agent (before 2026-12-08 as a handle from the key's name).
- A guest's own room gets none, as the assistants; a shared channel gets them (#14683). workspace.js lists them after the MCP aliases and before the people (the list is cut at ten), matched by handle or name prefix; never in a note.
- The list is the channel's `apps` as the screen took it. Adding or removing an agent in the channel's settings drawer (workspace_channel_agents.js) reads the channel again (`ws_channel_get`) and replaces `channel.apps` on the screen's object, so the @ list offers the change without a reload (PR #8450; before it the agent appeared only after the page was loaded again).

## Where is it tested?
- tests/workspace_app_handles_test.php: handles, tags and the picker's entries `ws_app_picker_entries()`; which applications are offered: `tests/workspace_app_mention_reach_test.php`.
