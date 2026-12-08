---
name: bug-hunt-areas-assistants-fold-help
description: Bug hunt of the folded rows and help of Site Settings › Assistants and agents (2026-12-08): three stale guide steps and doubled Still missing lines fixed, what read clean, what was left
---

## What was read?
- `includes/workspace/assistants_fold.php` (order, names, icons, each row's line, pill and attention, the facts each line reads, the list cut), `includes/workspace/assistants_help.php` (lines, guide titles, steps, links, the guide drawer), `includes/settings/fold.php`, and the callers in `includes/settings/workspace_assistants.php`.
- The facts were checked against their sources: `ws_claude_missing()`, `ws_ai_missing()`, `ws_voice_missing()`, `ws_voice_speech_missing()`, `ws_mcp_server_state()`, `ws_agent_seen_words()`, `ws_agent_request_counts()`, `ws_ai_requests.answered_at` (an INT time).

## What was fixed?
- Workspace agents' guide said every agent starts with an application made in Application Access and "choose its application". Since the model kind, Add an agent first asks Works through an application or Runs on a model; the steps now name both kinds, and poll and push only for an application agent.
- MCP servers' guide said "a ready-made connector takes one click" in Add a server. In Site Settings that drawer takes an address only; the ready-made connectors are added on their pages in Connections (`ws_mcp_settings_add_html()` with a form). The step now says so and links to Connections.
- Voice's guide said "Choose OpenAI … and give its key". Since CX9b OpenAI has no key field on the card: its key is the OpenAI connection's (`api/ai-connections-feature-cards.md`). The step now says connect OpenAI in Connections, or Custom address with its address and key, and links to OpenAI's page on Connections (`pg_ai_connection_page_url('openai')`).
- Voice's guide drawer lists the transcripts' and the spoken answers' missing sentences together; both name "The database has not been upgraded yet." and the cURL sentence, so each stood twice. `ws_settings_assistants_guide_drawer()` now lists a sentence once.
- Tests: `tests/settings_assistants_help_test.php` (`..._missing_once`, `..._steps_match_forms`).

## What read clean?
- The rows' order and faces, Claude's line (today's time, the date otherwise, no run yet), the switched parts' Ready / Off / Not ready with attention only when on, the agents' line (off agents not counted as not seen or waiting), the MCP pills' order, the templates' and bulk lines, `pg_settings_fold_pick()`, the row markup and ids, the list cut.
- Pinegrap AI's guide link to Site Settings › General › Software (`pgset-software` exists) and Application Access.

## What was left, and why?
- A turned-off MCP server is counted in "N servers" but named nowhere on the line, and keeps the Ready pill away from the others. Not a fault: the administrator chose it and the list shows its gray Off pill; naming it on the line would change the line the memory describes (`ui/settings-fold-rows.md`).
- "Still missing" in Pinegrap AI's and Voice's guides includes "… is switched off." when the switch is off on purpose. Same in both parts and in Claude's set-up drawer, so a behaviour, not a fault.

Related: docs/memory/ui/settings-fold-rows.md, docs/memory/ui/settings-assistants-help-lines.md, docs/memory/workflow/bug-hunt.md
