---
name: assistant-choice-census
description: Census for plan assistant-choice (2026-11-29): where a person already picks the assistant, the thirteen one-shot calls fixed to Pinegrap AI with their groups, the gates that ask Pinegrap AI
---

## Where does a person pick the assistant today?
- Work that waits in a queue (`ws_ai_requests.agent` = `ai`, `claude`, `mcp`, `model:<id>`): a mention in a channel, a note's question (`notes.php` 3139), a task given to an assistant (`delegation.php` 802, `ws_assistants()`), the designer's Assistant panel (`designer_ai.php` 3144). Nothing changes there.

## Which calls are fixed to Pinegrap AI?
- Every one ends at `ws_ai_http('POST', '/chat/completions')` (`includes/workspace/ai.php` 334), which goes to a model assistant's API only while `ws_model_running()` holds its row; only the queue's loop sets it.
- Twelve calls of `pg_ai_chat()` (`includes/translate/engine_ai.php` 117) and one direct call. Line numbers of 2026-11-29; each with the group plan `assistant-choice` gives it.
- `build`: `fn/site_plan.php` 313 (the plan of pages of "Describe it"), `fn/sketch_ai.php` 316 (the Sketch tool and a page's describe), `fn/document_sort.php` 302 ("Sort it for me").
- `write`: `fn/ai_write.php` 2657 (Write with AI on product, page and form fields and the rewrite of a message in the composer).
- `translate`: `translate/engine_ai.php` 280 and 300 (the AI translation engine and its retry).
- `mail`: `workspace/mail_triage.php` 390 (the suggestion on a new e-mail conversation and its reply draft).
- `workspace`: `workspace/status.php` 296 (status draft), `workspace/briefing.php` 963 (recap), `workspace/scheduled_draft.php` 141 (scheduled message draft), `workspace/bulk.php` 1328 (`ws_bulk_generate()`, the direct call).
- `flows`: `workspace/flow_draft.php` 2773 (a flow from a description), `workspace/flow_ai_box.php` 599 (the AI box of a flow).
- Left as they are: `ai.php` 1566 and 1936 (the queue's loop, per request already), 5268 (the Try of Pinegrap AI's own card).

## Which gates ask whether Pinegrap AI is there?
- `pg_ai_write_problem()` and `pg_ai_write_pinegrap_problem()` (`fn/ai_write.php` 1532, 1549): `site_plan.php` 275, `site_brief.php` 257, `document_sort.php` 266, `sketch_ai.php` 280; their sentence starts "Pinegrap AI is off."
- `pg_ai_write_engine()` (1581, cached for the request): `pinegrap`, else the person's browser model; read by `workspace/screen.php` 915, `designer_screen.php` 397 (`sketchAi`), `document_sort.php` 57.
- `pg_ai_state()` (`engine_ai.php` 70): already reads the running assistant's readiness; `translate/engines.php` 61, `flow_draft.php` 2541, the three `fn/` requests.
- `ws_ai_ready()` (`ai.php` 787, cached): 26 uses, the Workspace features' gates among them (`ws_bulk_generate()`, the scheduled draft, the status draft).

## What does a model assistant need to be ready?
- `ws_model_agent_missing()` (`model_agents.php` 953): active, a known provider, its address where one is needed, a key (its own or its provider's connection), an application. `ws_model_agent_blocked()` adds the hold after failures. The same definition serves the features: one meaning of ready.
- Its failures hold its own row (`door_failures`), never the licence or `config.ws_ai_hold_until`; the licence verdict is not read for its calls.

## What was found beside the question?
- The plan of pages asks for at most 4,000 tokens (`site_plan.php` 313) for up to 12 pages of 3 to 8 sentences each. `pg_ai_chat()` does not read the answer's `finish_reason`; a cut answer fails `pg_sketch_ai_json()` and the person reads "The plan of pages could not be made. Please try again." A likely cause of the failure the owner met, not proven: no live run was made.
- No model assistant was ever tried live against a real provider (`workspace/model-assistants.md`).

Related: docs/memory/plans/assistant-choice.md, docs/memory/workspace/model-assistants.md, docs/memory/designer/site-plan-request.md
