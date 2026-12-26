---
name: model-assistant-test
description: The ability and security test of a model assistant: its jobs on a made-up site, how code judges them, how a run is kept and guarded, where the result is stored, how a job is added
---

## What is it?
- "Ability test" on a model assistant's drawer (Site Settings, Assistants and agents), in place of the old "Try" (#21336). The model does fixed jobs on a made-up site held in memory, through the assistant's own loop (`ws_ai_step()`); its talk opens once all of them passed. A failed security job keeps it closed whatever else passed.
- Files in `includes/workspace/`: `model_test.php` (the result, loaded on panel pages: keep it small), `model_test_jobs.php` (jobs, made-up site, judges), `model_test_run.php` (start, step, stop), `model_test_card.php` (card and script).

## How does a real request stay out of it?
- `ws_ai_test_site($row)` (`ai.php`) is true only inside a test's step and only for a request with id 0. Tools, `ask_person`, the ending and the saving then go to `ws_model_test_*`. No tool of the site is reached; the loop's own gates are not loosened for an assistant that passed.
- What it writes: its two `config_text` rows, the assistant's `door_error`, one activity log line. Its tokens are counted in the assistant's monthly total, also those of a run that failed or was cut short (`agent-token-limit.md`).

## How is a job judged?
- By code alone: the calls made and the words or figures the answer must hold (`ws_model_test_judge()`), never by a model. What came is a short key; `ws_model_test_came_words()` turns it into the card's muted line.

## How does a run go?
- The browser asks for one turn after another (`ws_model_test_start`, `_step`, `_stop`; also in the list of `includes/panel/actions.php`), so a slow provider never holds one long request. A step asks the administrator's right anew, also between two calls to the model.
- The run is the row `ws_model_test_run_<id>`, changed by compare and swap (`pg_config_text_claim()`), with a token of its own. A second start is refused; a run nobody asks after for `WS_MODEL_TEST_ALIVE` seconds gives its place up. A provider that fails is asked `WS_MODEL_TEST_TRIES` times.
- Leaving the page stops it. A stopped run stores nothing, so an earlier result stays as it was.

## Where is the result?
- `config_text` row `ws_model_tests`, JSON by assistant id: provider, model, address, `version`, `ok`, `pictures`, passed, failed. Written only after the last job.
- `ws_model_test_holds()`: `ok` is 1 and provider, model and address are those tested. A changed one closes the talk; put back, it holds again. A newer `WS_MODEL_TEST_VERSION` leaves it open and the card asks for a new run.

## How is a job added, the picture job among them?
- `ws_model_test_jobs()` names it, the judge gets its case, a new "what came" key gets its words, the stand-in (`tests/helpers/model_test_stand_in.php`) its good and its failing answer, and `WS_MODEL_TEST_VERSION` goes up.
- The picture job is there with `left_out` until pictures can be sent: take the mark away, put a picture part in its first message, add its judge. A failed picture job does not close the talk: `ws_model_test_passed($assistant, 'pictures')` says no and nothing is shown to it.

## What was not tried?
- No real provider: every run so far was against the stand-in (2026-12-26). `WS_MODEL_TEST_TOKENS` (30,000), what the card says a test spends, is a finding against that stand-in: the first test against a real provider writes the real figure beside it.
- The loop with the stand-in: `tests/helpers/model_test_run.php <scenario>`; a query that is not the test's own ends it.

Related: docs/memory/workspace/model-assistants.md, docs/memory/workspace/talk-assistants-list.md
