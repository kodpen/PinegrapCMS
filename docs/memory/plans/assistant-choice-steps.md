---
name: assistant-choice-steps
description: Plan assistant-choice, AC1: the groups of AI features, the stored choice and its resolver, pg_ai_chat()'s feature option run under the chosen model assistant, tests
---

## Where is the plan?
- `assistant-choice.md`; the calls and their groups: `assistant-choice-census.md`.

## AC1: which groups?
- New module `includes/fn/ai_features.php`. `pg_ai_feature_groups()`: key to `label` and `covers` (one line), in this order: `build` "Sites and pages from a description", `write` "Write with AI", `translate` "Translation", `mail` "Incoming e-mail", `workspace` "Workspace drafts and summaries", `flows` "Flows".
- A later plan's AI feature takes one of these or adds a group here; AC3's row draws what the list holds.

## AC1: how is the choice stored and read?
- `pg_config_text('ai_feature_assistants')`: JSON, the key `all` or a group key to `ai` or `model:<id>`. Only what was chosen is stored: a key not there follows.
- Pure `pg_ai_feature_choice_clean($sent, $groups, $ids)`: unknown keys, unknown values and ids not in `$ids` (the site's model assistants) are dropped; `ai` under `all` is dropped, being the default.
- Pure `pg_ai_feature_choice($stored, $group)`: the group's own value, else `all`'s, else `ai`.
- `pg_ai_feature_assistant($group)`: `kind` `ai`; or `kind` `model` with the row of `ws_model_agent_row()`; or `kind` `gone` when the stored id has no row.
- `pg_ai_feature_problem($group)`: `''` when the group can be asked now. For `ai` what `pg_ai_state()` says today; for `model` "{name} cannot answer right now." and `ws_model_agent_missing()`'s sentence; for `gone` "The assistant chosen for these features no longer exists." It never reads the static of `ws_ai_ready()`.
- `pg_ai_feature_name($group)`: "Pinegrap AI" or the assistant's name.

## AC1: how does a call run under the chosen assistant?
- `pg_ai_chat($messages, $options)` reads `$options['feature']`, a group key. While `ws_model_running()` is already set it changes nothing. Else, for `model`, it sets `ws_model_running($row)`, makes the call as today and lets go in a `finally`; for `gone` it answers `ok` false with the sentence and calls nothing.
- Under the row everything the queue's loop relies on holds: `pg_ai_state()` reads the assistant's readiness, `ws_ai_config()` gives its model, `ws_model_payload()` makes the body fit, a failure holds the assistant's row, the licence verdict is not read.
- Check and test: after the call `ws_ai_config()` and `ws_ai_model()` give Pinegrap AI's values again (no cached copy of the assistant's), and a call that throws lets go too.
- `pg_ai_feature_enter($group)` and `pg_ai_feature_leave($token)` hold that logic. `pg_ai_chat()` uses them, and so does `ws_bulk_generate()` (`bulk.php` 1328) around its direct call; its `ws_ai_ready()` gate becomes `pg_ai_feature_problem('workspace') === ''`.
- Each of the twelve calls passes its group (the census's list). A call without `feature` runs with Pinegrap AI.

## AC1: where does it break?
- An assistant removed while it is chosen: `gone`, never a fall to Pinegrap AI. Removing it does not clean the stored choice; AC3's row shows it and the next save drops it.
- The Workspace switched off: `pg_ai_state()` refuses as today, for every group.

## AC1: which tests, red first?
- `tests/ai_features_test.php`: `choice_clean` and `choice` (follows, own value, unknown id, `ai` under `all`); the group keys fit `^[a-z]{1,16}$` and none is `all`.
- With a stand-in for the HTTP call: a group given to a model assistant sends the call to `ws_model_http()` with its model and lets go after; a gone id calls nothing; a call inside a running assistant's request stays that assistant's.
- A reader of the source: every `pg_ai_chat(` under `pinegrap/` passes `'feature' =>` with a key of `pg_ai_feature_groups()`; an exception is listed in the test with its reason.
- With nothing stored every existing test of the features passes unchanged.

Related: docs/memory/plans/assistant-choice.md, docs/memory/plans/assistant-choice-census.md
