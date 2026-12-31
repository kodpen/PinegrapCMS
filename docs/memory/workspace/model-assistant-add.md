---
name: model-assistant-add
description: A model assistant added by "+ Add" in Site Settings, Assistants and agents: provider, connection, model from the provider's own list, the application made with it, and the test after it
---

## How is a model assistant added?
- "+ Add", "A model on your own key", is a card of the Add window (`ui/settings-assistants-add-window.md`): name and handle, then provider, its connection and model, then "Add and try". Its own drawer opens and its Try is pressed: the ability test (`model-assistant-test.md`).
- The address `pgset-ws-agent-0-<provider>` opens it on that card with the provider chosen; it looks for the form's `kind` and `provider` selects.

## Where does the list of models come from?
- The provider's own model list (`GET /models`), read by the panel action `ws_model_list` for an administrator, with the connection's key. A name can always be typed: a list may be unreadable, and Azure OpenAI is called by the deployment's name.

## Which application does it write through?
- One made with it at its first save, without a secret, with the scopes of the other assistants' keys (`ws_assistant_key_scopes()`), owned by the administrator who saved. A later save keeps it.
- Deleting the assistant leaves that application in Application Access: it has no secret, so nobody signs in with it.

## Why does the form's script "adopt" what it writes?
- The dialog's guard against password managers puts back a value a script writes later than about a second after a press, with a notice. `ws_model_setup_script()` hands each field it fills (name, handle, model) to `pgSettingsAdopt()`.
- A drawer opened and shut with nothing typed puts its kind back, so the dialog does not ask to save.

## How fast is the pane with many assistants?
- 88 queries with one model assistant or 60 (sandbox, 2026-12-26); the drawers' token limits and month totals are read together (`ws_model_test_months()`). A drawer that reads its own row adds a query for every agent.

Tests: `workspace_model_setup_test.php`.
