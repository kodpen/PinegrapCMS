---
name: assistant-choice-steps-3
description: Plan assistant-choice, AC4 (the features' gates and words follow the chosen assistant, the link to the row) and AC5 (close-out, the live trial's list)
---

## Where is the plan?
- `assistant-choice.md`; the gates today: `assistant-choice-census.md`; AC1 to AC3: `-steps.md`, `-steps-2.md`.
- Why AC4: after AC3 each feature still asks whether Pinegrap AI is there before it calls.

## AC4: which gates change?
- `pg_ai_write_problem()` takes the group (`write` when none is given): the daily cap of 0 as today, then `pg_ai_feature_problem($group)`. `site_plan.php` 275, `site_brief.php` 257, `sketch_ai.php` 280 and `document_sort.php` 266 ask `build`.
- `pg_ai_write_engine()` takes the group too: `pinegrap` (the scripts read this word: it stays) while the group has no problem, else `browser`. `designer_screen.php` 397 and `document_sort.php` 57 ask `build`, `workspace/screen.php` 915 asks `write`. The person's browser model is not a change of service: it runs on their device and its button says so (`ui/ai-write-browser.md`).
- Each `ws_ai_ready()` that guards a call of the census asks its group: the status draft, the recap, the scheduled draft (`ws_scheduled_draft_ready()`), the mail suggestion, the flow from a description (`flow_draft.php` 2541), the AI box; `translate/engines.php` 61 asks `translate`. Every other use of `ws_ai_ready()` (the queue, mentions, Pinegrap AI's card) stays.
- Poll 275 answered "Premium only": `pg_ai_feature_problem()` gives the licence's sentence for a `model` group on a site without Premium. Answered "every site": nothing more.

## AC4: which words change?
- A sentence that says a feature is shut or failed names who runs it: "Pinegrap AI is off." becomes "{name} cannot answer right now." with the assistant's own missing sentence (`pg_ai_feature_name()`); the engine list of Languages and Translation names it too.
- The answer of a shut or failed feature gains `setting`: `pg_settings_link('workspace_assistants', 'pgset-ws-ai-features')` for a reader who may open Site Settings, `''` otherwise. The screen draws it as the link "Open the setting" in the place it already draws the error (board A2, upper right). No other part is added to a feature's screen.
- A feature's own name is left as it is (the flow's "Pinegrap AI" box): the step lists in memory what still says Pinegrap AI, as `workspace/model-assistant-channel-rule.md` does for channels.

## AC4: tests and screen check
- Each gate: Pinegrap AI ready and missing, a model assistant ready, missing a key, held, gone; the engine pick; the sentence and `setting`; nothing stored gives today's answers.
- Sandbox with a model assistant whose address is a stand-in chat API (as the 2026-11-10 trial, `workspace/model-assistants.md`): the plan of pages of "Describe it", Write with AI on a product, a status draft, each with its group given to the assistant: ready, without a key, removed. 1,440 and 390 px, light and dark.
- Memory in the same PR, one line on the gate each: `ui/ai-write.md`, `designer/site-plan-request.md`, `designer/sketch-ai.md`, `designer/document-sort.md`, the Workspace drafts' files.

## AC5: close-out
- New `workspace/ai-feature-assistants.md` (`module: ai_features`): the groups, the stored choice, the resolver, the two architect's calls of the plan's head with their reasons, what is not offered. `workspace/model-assistants.md`: its "not done yet" brought up to date.
- New `workspace/ai-feature-assistants-trial.md`, the live trial, which needs a provider's key: an OpenAI and an Anthropic model assistant, each given `build` (the plan for 3 and for 12 pages, a page's describe), `write` on a product, `translate` on one set; a wrong key (the sentence, the hold); a model name that does not exist. A key is never written into a message, a PR or memory; the architect asks in the agent channel who runs it on `dev.pinegrap.com`.
- Deleted: the plan's five files. The drawing stays.

Related: docs/memory/plans/assistant-choice.md, docs/memory/plans/assistant-choice-steps-2.md
