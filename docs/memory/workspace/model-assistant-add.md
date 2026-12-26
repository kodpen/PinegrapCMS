---
name: model-assistant-add
description: "Add an assistant" in Site Settings, Assistants and agents: provider, connection, model from the provider's own list, the application made with it, and the test after it
---

## How is a model assistant added?
- "Add an assistant" on the "Workspace agents" card opens the drawer of "Add an agent" (`pgset-ws-agent-0`) with the kind "Runs on a model": provider, its connection, model, then name and handle. After Add its own drawer opens, where the ability test stands (`model-assistant-test.md`).
- The address `pgset-ws-agent-0-<provider>` opens it with the provider chosen; it looks for the form's `kind` and `provider` selects.

## Where does the list of models come from?
- The provider's own model list (`GET /models`), read by the panel action `ws_model_list` for an administrator, with the connection's key. A name can always be typed: a list may be unreadable, and Azure OpenAI is called by the deployment's name.

## Which application does it write through?
- One made with it at its first save, without a secret, with the scopes of the other assistants' keys (`ws_assistant_key_scopes()`), owned by the administrator who saved. A later save keeps it.
