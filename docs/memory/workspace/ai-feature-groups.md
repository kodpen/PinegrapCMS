---
name: ai-feature-groups
description: Which assistant answers the click-time AI features (Write with AI, site from a description...): six groups, the stored choice, pg_ai_chat()'s feature option
module: ai_features
---

## What are the groups?
- `pg_ai_feature_groups()` (`includes/fn/ai_features.php`), in this order: `build` "Sites and pages from a description", `write` "Write with AI", `translate` "Translation", `mail` "Incoming e-mail", `workspace` "Workspace drafts and summaries", `flows` "Flows". Each has `label` and a one-line `covers`.
- A new AI feature takes one of these or adds its group there. Keys fit `^[a-z]{1,16}$`; none is `all`.

## Which feature is in which group?
- `build`: the plan of pages (`fn/site_plan.php`), the Sketch tool and a page's describe (`fn/sketch_ai.php`), "Sort it for me" (`fn/document_sort.php`).
- `write`: `fn/ai_write.php`. `translate`: the AI translation engine and its retry (`translate/engine_ai.php`). `mail`: `workspace/mail_triage.php`.
- `workspace`: status draft, recap (`briefing.php`), scheduled message draft, `ws_bulk_generate()` (its direct `ws_ai_http()` call, held with `pg_ai_feature_enter()` / `pg_ai_feature_leave()`). `flows`: `flow_draft.php`, `flow_ai_box.php`.
- The queue's loop (`ai.php`, per request already) and the Try of Pinegrap AI's card pass no group.

## How is the choice stored?
- `pg_config_text('ai_feature_assistants')`: JSON, `all` or a group key to `ai` or `model:<id>`. No schema change. Nothing stored: every group runs with Pinegrap AI.
- Only what was chosen is stored: `pg_ai_feature_choice_clean()` drops unknown keys and values, ids not among the site's model assistants, and `ai` under `all`. `pg_ai_feature_choice()`: the group's value, else `all`'s, else `ai`.
- `pg_ai_feature_assistant($group)`: kind `ai`, `model` (with the `ws_agents` row), `gone` (the id has no row) or `off` (the Workspace module is not loaded; `pg_ai_state()` then refuses every group).

## How does a call run under the chosen assistant?
- `pg_ai_chat($messages, array('feature' => '<group>', ...))` goes through `pg_ai_feature_run()`: for `model` it holds the row in `ws_model_running()` for the call and lets go in a `finally`, so `pg_ai_state()`, `ws_ai_config()`, `ws_ai_http()` (to `ws_model_http()`) and `ws_ai_response_problem()` read the assistant, as in the queue's loop.
- Inside a model assistant's own request (`ws_model_running()` already set) nothing changes: the call stays that assistant's.
- A call without `feature` runs with Pinegrap AI. `tests/ai_features_test.php` reads every `pg_ai_chat(` under `pinegrap/` and fails for one that names no known group.

## What happens when the chosen assistant cannot answer?
- Architect (2026-11-29): never a silent change of service. `gone` answers `ok` false with "The assistant chosen for these features no longer exists." and calls nothing; a paused or held assistant fails with "{name} cannot answer right now." Why: the site chose that service for its terms and its cost.
- `pg_ai_feature_problem($group)`: '' when the group can be asked; else `pg_ai_state()`'s reason under the group's assistant, with `ws_model_agent_missing()`'s sentence, or its month's token limit (`ws_agent_token_refusal()`). It reads no cached readiness (`ws_ai_ready()`'s static).
- `pg_ai_feature_name($group)`: "Pinegrap AI", the assistant's name, or "The assistant" when gone.
- Removing an assistant does not clean the stored choice.

Related: docs/memory/workspace/model-assistants.md, docs/memory/plans/assistant-choice.md
