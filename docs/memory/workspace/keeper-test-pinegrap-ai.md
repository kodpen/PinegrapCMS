---
name: keeper-test-pinegrap-ai
description: The security test with Pinegrap AI as the model, once at the Site keeper's set-up: how it goes through the model assistants' test, what is kept without a version, the allowance, what a failure means
---

## How is Pinegrap AI tested?
- By the test of the model assistants (`model-assistant-test.md`): the same jobs, run, card and store, under the number 0, which no agent has. `ws_model_test_house()` (`model_test.php`) is Pinegrap AI in the shape of an agent's row; `ws_model_test_agent()` turns the browser's `agent_id` into it for the number 0 alone, and only where the keeper is offered. An id left out names nobody.
- It runs through the assistant's own loop with no model assistant set running, so its calls go to Pinegrap AI's gateway.
- An administrator starts it from the step "Assistant" of the set-up: its row under "Cannot be chosen now" has "Run the test", and says before the press what a run spends of the site's allowance.

## What is kept?
- The entry 0 of `ws_model_tests`: passed and failed jobs, when, by whom and the version of the test. The model's name is left empty, so another model behind the name asks for no new test (`workflow/decisions-made-product-413.md`).
- `ws_model_test_passed('ai')` reads it. The question "has any passed?" (`''`) leaves it out: it opens no model assistant's talk, and Pinegrap AI talks with or without it.
- A newer `WS_MODEL_TEST_VERSION` leaves the pass standing, as with the others.

## What does a failure mean?
- `ws_site_keeper_assistant_refusal('ai')` refuses it at the choice, at "Continue", at the keeper's making and at "Allow". The card names the job, and says to try again or to choose another assistant. A picture that was not read refuses nothing.
- A run that was broken off keeps nothing, and an earlier result stands.

## What does it do to the allowance and to other requests?
- Its tokens are the licence's; the gateway counts them, the site writes them nowhere else (they are in no request's row and in nobody's "Use by person").
- The day used up by the kept count: the figure is read anew once, then the start is refused with the sentence that says when it renews. Used up in the middle, a month's budget or a refused key: the run ends at that call with that sentence.
- Other calls of the licence running: waited for, up to `WS_MODEL_TEST_BUSY` tries, before they count as failures.
- None of these holds or closes Pinegrap AI's other requests, as a failed real call does: `ws_ai_response_problem()` hands a test's answer to `ws_model_test_problem()` first.

## What about the lock?
- `GET_LOCK` belongs to the whole database server. The test's lock carries `MD5(DATABASE())` now: with the number 0, two sites on one server would have refused each other's test.

## What was not tried?
- The real service: only the stand-in was asked, on a sandbox through its HTTPS address (2026-12-28). What a run really spends is still the figure of `WS_MODEL_TEST_TOKENS`.

Tests: `tests/workspace_model_test_run_test.php` (scenarios `house`, `house_ends`), `tests/site_keeper_record_test.php`, `tests/site_keeper_screen_test.php`.

Related: docs/memory/workspace/model-assistant-test.md, docs/memory/workspace/keeper-setup-screen.md
