---
name: ai-features-pinegrap-ai
description: The AI features that answer inside a click run only with Pinegrap AI (owner 2026-11-29, poll 277): the thirteen calls, why a site chooses no other assistant, where a person does pick one
---

## Who runs the features that answer inside a click?
- Pinegrap AI and nothing else. Owner (2026-11-29, agent channel poll 277): "Seçim hiç olmasın". A site chooses no other assistant for them and no row "AI features" is built in Site Settings (`workflow/decisions-made-product-127.md`).
- His reason (messages 16054, 16055): Pinegrap AI is the way a Premium licence is sold; if needed Pinegrap AI uses other AI services behind it.
- A better model for these features is therefore the Pinegrap AI service's own change: a site asks the service and takes the model it offers (`ws_ai_model()`), so a site and this repository do not change.
- Plan `assistant-choice` was stopped by this answer and the PR of its first step (#12545) closed unmerged. A later proposal to let a feature ask a model assistant meets this entry first.

## Which calls are these?
- Every one ends at `ws_ai_http('POST', '/chat/completions')` (`includes/workspace/ai.php`), which goes to a model assistant's API only while `ws_model_running()` holds its row; only the queue's loop sets it.
- Twelve calls of `pg_ai_chat()` (`includes/translate/engine_ai.php`) and one direct call, counted 2026-11-29:
- Sites and pages from a description: `fn/site_plan.php` (the plan of pages of "Describe it"), `fn/sketch_ai.php` (the Sketch tool and a page's describe), `fn/document_sort.php` ("Sort it for me").
- Write with AI: `fn/ai_write.php` (product, page and form fields, the rewrite of a message in the composer).
- Translation: `translate/engine_ai.php`, the AI translation engine and its retry.
- Incoming e-mail: `workspace/mail_triage.php`, the suggestion on a new conversation and its reply draft.
- Workspace drafts: `workspace/status.php` (status draft), `briefing.php` (recap), `scheduled_draft.php` (scheduled message), `bulk.php` (`ws_bulk_generate()`, the direct call).
- Flows: `workspace/flow_draft.php` (a flow from a description), `flow_ai_box.php` (the AI box of a flow).

## Which gates ask whether Pinegrap AI is there?
- `pg_ai_write_problem()` and `pg_ai_write_pinegrap_problem()` (`fn/ai_write.php`): the plan of pages, the site brief, "Sort it for me", the Sketch tool; their sentence starts "Pinegrap AI is off."
- `pg_ai_write_engine()`: `pinegrap`, else the person's browser model (`ui/ai-write-browser.md`).
- `pg_ai_state()` (`engine_ai.php`) and `ws_ai_ready()` (`ai.php`, cached for the request): the translation engine, the flow from a description, the Workspace drafts.

## Where does a person pick the assistant?
- Work that waits in a queue (`ws_ai_requests.agent` = `ai`, `claude`, `mcp`, `model:<id>`): a mention in a channel, a note's question, a task given to an assistant (`ws_assistants()`), the designer's Assistant panel. Poll 277 changes nothing there: a model assistant still answers in channels on every site (`model-assistants.md`).

## What was found beside the question?
- The plan of pages asks for at most 4,000 tokens for up to 12 pages, and `pg_ai_chat()` does not read the answer's `finish_reason`: a cut answer reads as "The plan of pages could not be made." A likely cause of the failure the owner met (message 15991), not proven. Its fix is issue #12546.
- No model assistant was ever tried live against a real provider (`model-assistants.md`).

Related: docs/memory/workspace/model-assistants.md, docs/memory/designer/site-plan-request.md, docs/memory/workflow/decisions-made-product-127.md
