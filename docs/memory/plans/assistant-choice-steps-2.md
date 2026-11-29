---
name: assistant-choice-steps-2
description: Plan assistant-choice, AC2 (a cut answer is told, the plan of pages gets room) and AC3 (the row "AI features" of Site Settings › Assistants and agents: its line, fields, save, tests)
---

## Where is the plan?
- `assistant-choice.md`; boards A1 and A2 of `ui/assistant-choice-drawing.md`. AC1: `assistant-choice-steps.md`.

## AC2: what changes?
- `pg_ai_chat()` answers a fourth key `cut`: true when the answer's `finish_reason` is `length` (Anthropic's `max_tokens` arrives so, `model_agents.php` 530).
- A feature that reads JSON from the answer and cannot read it says, when `cut` is true, that the answer was cut short and what to ask less of, in place of "could not be made": the plan of pages (fewer pages), the Sketch tool, "Sort it for me", a flow from a description. Board A2, lower right.
- The plan of pages asks for room by its pages: pure `pg_site_plan_room($pages)`, about 600 tokens a page plus 1,500, never under today's 4,000; the numbers are named constants beside `PG_SITE_PLAN_PAGES`.
- Tests: `room` for 1, 6 and 12 pages; `cut` with a stand-in answer; the plan's sentence when cut. Memory: `designer/site-plan-request.md`.
- Not proven: that this is what failed for the owner; no live run exists. The PR says so.

## AC3: where is the row and what does it say? (board A2)
- A new part of the pane: key `ws-ai-features` after `ws-agents` in `ws_assistants_fold_order()`; name "AI features", icon `bi-magic`, tone `pg-tone-blue`; its card `pgset-ws-ai-features` in `includes/settings/registry.php` (label, search words, the fold's map).
- Its line: "All by {name}" when no group differs from "Every feature"; else "{N} groups by another assistant · the rest by {name}". No pill then.
- A group given to an assistant with a problem (`pg_ai_feature_problem()`, kind `model` or `gone`): the line is "{name} cannot answer", pill "Not ready", attention, so the row opens by itself. Pinegrap AI's own problems stay its own row's.

## AC3: how is the opened row put together? (board A1)
- One column, the pane's ordinary parts (`ui/settings-fold-rows.md`): one help line; the field "Every feature", a plain select of Pinegrap AI and the site's ready model assistants as "{name} · {provider}", its help "A group not chosen below follows this."
- The kicker "Groups", then a line a group of `pg_ai_feature_groups()`: label and `covers` on the left, its select on the right: "Same as every feature" first, then the same options. A chosen assistant that is not ready stays in its list.
- Under a select that resolves to a model assistant: its provider's terms in one line (`ws_model_provider_terms()`). Under one with a problem: the problem's sentence in the look's invalid state, in place of the terms.
- Last: the link "Add a model assistant", which opens the row Workspace agents. With no model assistant on the site the selects hold Pinegrap AI alone and one line says "This site has no model assistant yet."
- At 390 px a group's select goes under its text.
- If the owner answers poll 275 "Premium only": on a site without Premium the selects are disabled and the line reads "Premium licence needed", pill "Off" (board A3, right). The architect writes his answer here before AC3 starts.

## AC3: save, tests, screen check
- Fields `ai_feature[all]` and `ai_feature[<group>]` with `''`, `ai` or `model:<id>`, in the pane's save module; cleaned by `pg_ai_feature_choice_clean()`, written by `pg_config_text_save()`.
- Tests: `tests/settings_assistants_fold_test.php` (the order, the line in its four states, attention); the save's clean. Translations with `tools/tr_add.php`; the Turkish words are the drawing's.
- Sandbox with the Workspace on and two model assistants, one without a key: 1,440 and 390 px, light and dark; every state of board A2; a save, a reload, the search for "AI features".
- Memory in the same PR: `ui/settings-fold-rows.md` (the order, the row's line), a new `ui/settings-ai-features-row.md`.

Related: docs/memory/plans/assistant-choice.md, docs/memory/ui/assistant-choice-drawing.md
