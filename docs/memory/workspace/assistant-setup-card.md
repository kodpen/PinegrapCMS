---
name: assistant-setup-card
description: A named assistant that is not set up (a model provider, Pinegrap AI, Claude): its "Not set up" row in every @ list and the setup card above the field, who gets "Set it up", what the card says, where it is not offered, what it costs
---

## What happens when an assistant is named that is not set up?
- Every field with an `@` list (a channel's box, a talk, a note's question, a task's note) offers it as a row marked "Not set up". Choosing the row writes nothing and sends nothing: a setup card stands above the field, for that person alone, and "Close" or Escape gives the focus back.
- The rows: Claude and Pinegrap AI where they lack something, a model assistant that lacks something, and each provider of `ws_model_providers()` no assistant of the site uses. A bare `@` lists only the first three; a provider comes with its typed name.
- Left out: a paused assistant and its provider (switched off on purpose), and a Pinegrap AI that only its licence stops (its old text row stays).

## What does the card say, and to whom?
- What is missing by kind alone (`ws_setup_missing_words()`: the key, the model, the test, the application …), never a value or who typed it.
- `ws_setup_payload()` puts `href` only into an administrator's answer (role 0); anybody else reads "An administrator can set this up." The script does not decide it.
- "Set it up" opens Site Settings, Assistants and agents: `pgset-ws-agent-5`, or `pgset-ws-agent-0-openai` for "Add an agent" with the provider chosen (`jumpDrawer()` in `backend.src.js`).
- `jumpDrawer()` also writes the chosen values into the dialog's `held` list: its guard against a password manager's fill put the kind back otherwise.
- When the settings dialog closes the standing cards ask again and go, or say what is missing now.

## Where are the rows not offered?
- In a channel closed to Pinegrap AI on purpose (`ai_access` 2: no Pinegrap AI and no model, `model-assistant-channel-rule.md`) and for Claude where `claude_access` is 2; in a guest's room, a direct message or a channel the person cannot read; to somebody who may not use assistants. A discussion follows its channel. An undecided channel (0) offers them, as the card sends nothing.
- The old rows "Not connected yet: send it to see how to set it up" of Claude and Pinegrap AI still show in a closed channel.

## What does a model assistant answer that lacks its key or application?
- The card's sentence at once, as a line of the channel, a note or a talk (`ws_setup_sentence()`, `ws_agent_unready_line()`); no request waits.

## Where is it, and what does it cost?
- `includes/workspace/assistant_setup.php`, the panel action `assistant_setup`, `assets/js/pg_assistant_setup.js` (in the Workspace and the assistant bundle), the kind `setup` of `assistant-asking-cards.md`.
- Asked the first time an `@` list opens in a place, so opening a channel makes no extra request. `ws_model_agents_read()` reads keys and applications for the whole list: without it each assistant cost a query.

Related: docs/memory/workspace/assistant-asking-cards.md, docs/memory/workspace/model-assistants.md, docs/memory/workspace/workspace-mention-picker.md
