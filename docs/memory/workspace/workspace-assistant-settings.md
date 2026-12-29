---
name: workspace-assistant-settings
description: Claude and Pinegrap AI in Site Settings (Assistants and agents) and on Workspace Settings: names, shared saves, an unchanged pane Save, the secret drawer
---

## Where is the card?
- PR #8801 (SW3 of the Workspace settings move, [[workspace-settings-overview]]): in Assistants and agents, section `pgset-ws-claude`, card in `includes/settings/workspace_assistants.php`, writes in `workspace_assistants.save.php`. The old screen's address redirects here (PR #8931).
- `pg_settings_legacy_anchors()` maps `ws-claude` to the new card; the bulk-delete switch and its anchors: `ui/settings-deletion-gates.md`. Pinegrap AI (`pgset-ws-ai`, anchor `ws-ai`) followed in PR #8832 (SW4b), the agents in SW4a ([[workspace-agent-settings]]), the MCP servers in SW5 ([[workspace-mcp-settings-dialog]]).

## How are the cards drawn?
- Each card sits in its folded row (#10807, `ui/settings-fold-rows.md`), whose head carries name, state line and pill (`ws_assistant_state_pill()`: Ready teal, Not ready amber, Off gray); the card has no frame or heading there.
- Claude's and Pinegrap AI's are drawers of the one list (`ui/settings-assistants-list.md`). Claude's holds the fold "Application and key" and opens two more (#10898, `ui/settings-claude-row.md`). Pinegrap AI's, and Voice's row: `ui/settings-ai-voice-rows.md`. Names and saves unchanged.

## How do the two screens share one card and one save?
- `ws_settings_claude_drawer($viewer, $credentials, $form, $in_dialog, $agent)` draws it: no `<form>` of its own, fields named `ws_*`, buttons named submit buttons of the settings form `$form` (`ws_assistant_own_button()`).
- Claude's connection: `ws_claude_settings_input($_POST, $prefix)` reads `claude_*` (old) or `ws_claude_*` (dialog) alike; `ws_claude_settings_save()` checks everything, then writes; a refusal names its field (app_id, routine_url, token, summary_channel) and the dialog marks `ws_claude_<field>`.

## Why does a pane Save not always write Claude's connection?
- The pane posts every field with each Save; a write clears `ws_claude_error` and the routine's wait. `ws_claude_settings_changed()` (pure) skips it when nothing differs.
- The card is role 0's: for others the fields are disabled (not posted) and the save module leaves them alone.

## How does Pinegrap AI's card save?
- `ws_settings_ai_drawer($viewer, $form, $in_dialog)` reads, `ws_ai_drawer_html($v)` draws; fields `ws_ai_enabled`, `ws_ai_app_id` (old `ai_*`), read by `ws_ai_settings_input()`. `ws_ai_settings_check()` refuses a missing application or Claude's (as stored, or as posted for Claude in the same save); `ws_ai_settings_write()` stores, logs and asks the licence again. Skipped when `ws_ai_settings_changed()` is false.
- Buttons `ws_ai_test`, `ws_ai_key_create` run after the save (`ws_ai_settings_post(..., true)`). The key has no secret, so no drawer.

## Which buttons run after the save?
- `ws_claude_test`, `ws_claude_key_create`, `ws_claude_key_reset` (value 1): `ws_claude_settings_post(..., true)`, a refusal a warning, as the pane is stored by then. Reset asks with an inline `confirm()`; Cancel posts nothing.

## How is a new secret shown in the dialog?
- The pane drawn after Create or Reset reads `ws_assistant_credentials` (Claude's only, role 0, never for the search index) and hands a drawer `pgset-ws-claude-secret` ([[workspace-assistant-keys]]); "Show the new secret" in the fold "Application and key" opens it, pressed once by a script as the pane arrives.
- The tick and Close stand in the drawer's foot (`ws_claude_credentials_drawer_foot_html()`). Close waits for "I have copied it…", closes it and removes the secret and the button. X, Escape and the scrim only hide it until the pane is drawn again.

Tests: `tests/settings_workspace_assistants_test.php`, `settings_workspace_assistant_cards_look_test.php`.
