---
name: workspace-proposer-name
description: Who a proposal is named after: proposerText() heads the cards in workspace.js, ws_change_proposer() names it in decisions and refusals; a model assistant by its own name
---

## Whose name stands over proposed cards?
- The one that proposed: Claude and Pinegrap AI in texts of their own, a model assistant, an MCP server's agent and any other application by the name the message shows. `proposerText(message, channel, texts)` in workspace.js decides it for every heading: "Changes … proposes", "Flows … drafts", "Tasks … proposes", "Page change … proposes", and for the line of a change whose record moved on.
- A new text that says who proposed takes three keys (`ai`, `claude`, `named`) and goes through it; `tests/workspace_proposer_name_test.php` refuses a second choice between Claude and Pinegrap AI.
- An application's proposal keeps the name on its change (`change.proposer`), before anything else.
- Before (#21933) a model assistant's cards said "Changes Claude proposes".

## Which name is it?
- In a channel or a discussion the assistant's row (`messageAgentMarks()`), so a renamed one is renamed on its old cards; once it left the channel or was deleted, the message's sender, "<name> (application)".
- In a task's drawer the name of the run (`item.assistant.name`, `workspace_task_delegate.js`); a deleted one reads "AI assistant" there (`ws_assistant_name()`), as its key says nothing.
- It is a person's free text: set with `textContent`, never as HTML.

## What do the server's sentences say?
- `ws_change_proposer()` gives an application's or a model assistant's name, '' for Claude, Pinegrap AI and an MCP agent. The decision, the Site Log, the refusals, a bulk change's decision and the timeline read it.
- An Undo's sentence ("… back as it was before … changed it") asks `ws_change_maker()`, which always has a name: the Site keeper, else the proposer, else Pinegrap AI, "MCP server" or Claude. Before, the place was empty for all but an application and a model assistant (#22744).
- `ws_change_model_name()` cleans the name (`ws_proposal_name_clean()`): it goes into a decision's words, where `<@user:1>` would mention a person. So "Trial <b>" reads "Trial b" there.
- A sentence that leaves the site (an order's cancellation reason) names the person who applied it, as for an application (`ws_change_sentence()`).
- A task note a model assistant proposed is written through its own application, of a deleted one as the person who applies it.

## What Turkish fits a name?
- One without an ending: "{var:1} tarafından önerilen …", "{var:1} önerisiyle".

## What still says Claude?
- GET /workspace/changes and /workspace/decisions give `agent` `claude` for a model assistant's change (`ws_change_agent_key()`).
- The decision's words for an MCP agent's change: `timeline-hunt.md`.
