---
name: settings-assistants-add-window
description: Site Settings › Assistants and agents, the Add window: four starting cards, the steps Who, Connection, Try, deep links, the application and key made in it, the key shown once
---

## What does "+ Add" open?
- Owner (2026-12-28): one window with four starting cards; an agent's application and key are made in it. `ws_settings_assistants_add_drawer()` (`includes/workspace/assistants_add.php`), id `pgset-ws-agent-0`: a model on your own key, Claude (not once added), an agent that connects from outside, an MCP server. Claude's and the outside agent's card have their mark, the other two an icon (`ui/agent-marks-drawn.md`).
- After a card the steps Who, Connection, Try, under those names everywhere. A model and an outside agent go on in the window; Claude's card opens `pgset-ws-claude-setup`, the server's `pgset-ws-mcp-add`, which show the same line of steps.

## How do the steps work?
- The drawer holds one `[data-ws-steps]` root (its value is the step shown), a `[data-ws-step]` part a step and the foot of `ws_assistants_add_foot_html()`. `ws_assistants_add_script()` moves all three windows; it is bound once.
- A part not shown is `d-none`, still in the form: every field carries `form=` and is posted. `[data-ws-needs]` marks what "Continue" asks for.
- A refused save returns to its field: the script watches `data-pg-sm-marked` (the dialog) and a new `.is-invalid` (the page, marked by the panel's script after the page is drawn).
- The kind is a hidden select; the card sets it. A script that sets it (a deep link, the way back from Connections) sends `change`: the window opens at Connection when name and handle are filled, else at Who.

## Which addresses open it?
- `pgset-ws-agent-0` the cards, `pgset-ws-agent-0-<provider>` the model's steps with the provider chosen, `pgset-ws-claude-setup` and `pgset-ws-mcp-add` their own first step.

## Who makes the application, and with what?
- An outside agent: "A new application and key" (field `app_make` 1) or one that is there (`app_make` 0 and `app_id`). `ws_agents_settings_write()` makes it with `api_app_create()` after every check has passed, for role 0 only, as the save always asked.
- Its scopes: `ws_assistants_add_app_scopes()`, read and write of the Workspace, cut to what the person may hand on; none of that is a refusal. More is given in Application Access.
- A model's application is made without a secret, as before (`workspace/model-assistant-add.md`).

## Where is the key shown?
- Once, in `pgset-ws-agent-secret`, over the new agent's own drawer. The save hands it over in the session; the next draw takes it out, sends `no-store`, and skips the search index. Closing the drawer empties it. Claude's key uses the same place.

## What runs after the save?
- `ws_assistants_add_after_script()`: the agent's drawer opens, then the secret, or a model's Try is pressed. It waits until the drawer has stopped sliding: a card scrolled to earlier drags the whole dialog sideways.
- A new assistant is in no channel; Channel settings, "Add to the channel", puts it there. No server check holds an untested one out.

## What does it cost?
- No query: 93 with no agent, 97 with 5 or 40, before and after. The first answer grows by about 20 kB (191 to 211 kB with none, 330 to 351 with 5, 1,178 to 1,203 with 40; sandbox, 2026-12-29).

Tests: `tests/settings_assistants_add_test.php`, `tests/settings_workspace_agents_test.php`.

Related: docs/memory/ui/settings-assistants-list.md, docs/memory/workspace/workspace-agent-settings.md, docs/memory/ui/settings-claude-row.md
