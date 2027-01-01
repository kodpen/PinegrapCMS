---
name: assistants-any-model-steps
description: Steps AM1-AM11 of the plan assistants-any-model: the provider registry, the Responses translation, pictures, the test, the talk, the setup card, the simple setup, the guides, the trial
---

## Which steps?
- AM1 (M) `free` (`includes/workspace/model_agents.php`, `fn/ai_connections.php`): the registry's rows gain their marks (tools, pictures, a typed address, the API's shape) and the names people type (pure). New rows by `assistants-any-model-providers.md`, each with its Connections row and its terms read on the day.
- AM2 (M) after AM1: the translation to and from a "Responses" API, as the Anthropic one is built, for a provider whose newest models call tools only there. Tests on the documented shapes.
- AM3 (M) after AM2: pictures by the provider's mark (an address or the picture itself), so attachments, the screen and a draft are seen; a PDF goes as the provider takes it, or the tool says it could not be shown.
- AM4 (M) after AM1: the test of `assistants-any-model-test.md`: the made-up site, the jobs, the security jobs, the judge, the stored result, the card of `assistants-any-model-cards.md`. Tests with a stand-in chat API that passes and one that fails each job. Screen check.
- AM5 (M) `free`, beside AM1 (the talk's files): one function for a talk's assistants, which asks the stored result (no model assistant passes until AM4 is in); the column, the Assistants group, a note's question, the digest's writer. Screen check.
- AM6 (M) after AM5: the Artifact Canvas tab, the Studio tab, the dashboard card and the card that starts a flow. A 3D drawing asks the licence as today. Screen check.
- AM7 (S) after AM5: what still differs: a permission asked again goes to the assistant that asked; "Think deeply" by the provider's own parameter or switched off with its tip; the duty text; the wait for the database after a long answer; the top bar's button and the column agree; an answer names its model.
- AM8 (M) after AM5 and AS1 of `assistant-asks-alike-steps.md`: the setup card and the picker's rows of `assistants-any-model-cards.md`, for a model assistant, Pinegrap AI and Claude. Screen check.
- AM9 (M) after AM4: "Add an assistant" as the plan describes; its application is made with it. Screen check, and the speed of the settings pane as its last check.
- AM10 (S) `free` (`includes/api/app_guides.php`): the guides for the assistant apps that connect to the site's MCP server today, each read on its own help page on the day.
- AM11 (S) after all, by the architect: each provider of the first round run through the test on dev with a real key the owner connects, then asked in a talk and on the canvas. The models that passed become the setup's hints. Findings with their counts to `workspace/`, this plan and its files deleted. Owner (2026-12-31, `workflow/decisions-made-product-496.md`): made after the launch, once he connects a key on dev; the step is given to nobody before that.

## What does every step keep?
- `php tools/test.php workspace_model`, `check_api_schema.php`; texts through `lang()` and `php tools/tr_add.php`; no key in a log, an error or a test.
- A provider's fact (an address, a limit, a term) is a finding read on a day: the step that rests on it reads the page again (`workflow/memory-finding-confirmed.md`).
