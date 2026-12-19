---
name: flow-ai-box-hunt
description: Bug hunt of the flow's Pinegrap AI box (kind ai, flow_ai_box.php), 2026-12-19: what was fixed, what read clean, what was left
---

## What was fixed?
- Outcomes shifted: the canvas keeps a blank or repeated outcome in its place with a port (class_N), but `ws_step_ai_normalize()` dropped it, so every later arrow sat on the wrong outcome (or publishing failed on "not one of its outcomes").
- Now every place is kept and `ws_step_ai_problems()` refuses a blank, repeated or `other` name; `ws_step_ai_class_index()` never matches a blank or `other` slot; the model and the try text get only the named ones (`ws_step_ai_named()`).
- Extract read `"found": "false"` or `"no"` as found (any non-empty value): now `ws_step_ai_true()`, which also takes Turkish "evet" as yes (a model answering in the site language).
- A JSON answer with a brace in the words after it ("… {order}") read as no answer and was asked again until the deadline: `ws_step_ai_json()` tries each closing brace from the last.
- "1 234,56 TL" gave 1: thousands set apart by a space or no-break space now read whole in `ws_step_ai_number_in()`, only when every later group has exactly three digits and no digit group follows: "532 123 4567" (a phone number) gives 532, not 532123.
- A bare name in a fence with a language ("```text\nComplaint\n```") went out on other: the fence is dropped first.
- A filled text longer than the 64 KB step result was left out of it by `ws_flow_result_pack()`, so the model was asked about "(empty)" and the box settled on a made-up answer: `ws_step_ai_kept()` cuts prompt and text to their limits, then the text on a letter until it fits; the failed call's reason is cut to 500 characters so the repack keeps the text.
- Tests: `tests/workspace_flow_ai_box_hunt_test.php`.

## What read clean?
- Unknown mode → write; prompt/text limits cut by letter (`mb_substr`); closes_in 0, negative, fraction, text, over 720.
- `ws_step_ai_check()`: refuses without `ws_ai_ready()`, a hold is no refusal.
- The text goes only inside `pg_ai_data_block()` (which defuses `<<<`); nothing else of the run is sent.
- Comma and dot decimals, currency, percent, PG-1042; classify with quotes, a trailing period, any case (Turkish too), a prefix of another class (exact match only).
- The wait: one conditional UPDATE running → waiting; the call settles only from waiting with its own key; the hourly look claims the step by moving wake_at (`ws_flow_steps_recheck()`), so two looks do not both call; wake_at never past `claimed_at + closes_in`; deadline from claimed_at; times are Unix seconds. `ws_step_result_shown()` lines go through lang().

## Which language does the box answer in?
- Architect (2026-12-19, agent channel note 39): always the site's, never the language of the request or person that ran the flow, as the flow belongs to the site. `ws_step_ai_call()` passes `ws_ai_site_language_name()` (ai.php: `TRANSLATION_SOURCE_LANGUAGE`, else the enforced, else the default software language, else English); the other callers of `ws_ai_language_name()` are unchanged. A per-box language choice is a separate feature, not built.

## What was left?
- The filled prompt is sent outside the data block (decided: the user message is the filled prompt); a run value put into the prompt is not quoted.
