---
name: keeper-setup-screen
description: The Site keeper's screen (site_keeper.php): what opens it, what it shows before a keeper can be had, the set-up steps "Assistant" and "Duties", which assistant may be the keeper, the ready duties
---

## What opens the screen?
- `site_keeper.php`, administrators only, from "Open the Site keeper" in the row "Site keeper" of Site Settings › Assistants and agents. No row of the main menu or of the Workspace list. While `WS_SITE_KEEPER_OPEN` is false the row is not drawn and the address shows one sentence.
- It draws and calls the keeper's own functions and holds no rule of its own (Architect, 2026-12-27): a rule that is missing goes into the keeper's file, not into the screen.

## Which file draws what?
- `ws_keeper_screen_view()` (`site_keeper_screen.php`) says what is shown: update, closed, offer, empty, or step 1, 2, 3. A removed keeper is none; step 3 needs a kept proposal, else step 2.
- `site_keeper_setup.php`: the steps' markup. Steps 1 and 2 stand in one page and `assets/js/site_keeper.js` shows one, so Back loses no text. Step 3 is always drawn from the proposal the site keeps.
- `site_keeper_ready.php`: the ready duties, a text each. A new one is a text there with its Turkish; it says first when it wakes and gets no right of its own.

## What does "Continue" of "Duties" do?
- Panel action `ws_site_keeper_ask`: the assistant is judged, the quiet hours are saved, `ws_keeper_ask()` works out the plan, the record is made if there is none, `ws_keeper_propose()` keeps the plan. Nothing is allowed by it. An answer that does not come leaves no record.
- The reports go first to the address of who sets it up; a plan that is there keeps its own addresses and channel.

## Which assistant may be the keeper?
- `ws_site_keeper_assistant_refusal()` (`site_keeper.php`), asked by the screen, by "Continue" and by `ws_site_keeper_create()`: a model assistant whose test holds for the model it runs on, Pinegrap AI once it passed the same test (`keeper-test-pinegrap-ai.md`), an application agent under its own rules (`ws_site_keeper_agent_refusal()`).
- An assistant that is not tested shows "Run the test", which opens its test's card in the list; `ws-model-test-done` of the card's script draws the list again once one more can be chosen. One that lacks a key leads to its settings.

## How fast is it? (sandbox, 2026-12-27)
- 68 queries empty, 75 at the set-up with 3 or 33 model assistants, about 45 ms, 205 KB. The tests' cards read their months once for all (`ws_model_test_months()`); before, a query an assistant.

## Which trap was met?
- `field-sizing: content` on a textarea in a grid: one long word made the page 1,528 px wide on a phone. The track is `minmax(0, 1fr)` and the field `width: 100%`.

The step "Permission": `keeper-permission-step.md`.

## What if a watch duty may not read something?
- "Watch the site" and "Watch security" read with Pinegrap AI's application, the site's model assistants too. It is made without `system:read` and `site_log:read` (`api_assistant_scopes_left_out()`), so once the duty is picked a line names what it cannot read, the permission by its label and "Application Access" (`ws_keeper_setup_lacking()`). The set-up gives no permission by itself.
- `ws_keeper_ready_tokens()` there: a row a duty, the least a run of it is reckoned with (`site-keeper-ceilings.md`).
- Architect (2026-12-28): the watch ships every six hours, 180,000 of the shipped 300,000 tokens a day; every hour (1,080,000) is the person's choice, and the step "Permission" says it will not run every time.
- `ws_keeper_ready_watches()` holds which kinds of `ws_watch_kinds()` each duty looks at: a kind added to a duty's text is added there.

## What of the duties of a keeper that was removed?
- For 30 days the step "Duties" offers those of the keeper removed last (`ws_keeper_setup_again()`), each with its old key: a page of a kept notebook is matched by the key, and a page without its duty goes with the weekly upkeep.

Tests: `tests/site_keeper_screen_test.php`, `tests/site_keeper_record_test.php`.

Related: docs/memory/workspace/keeper-permission-step.md, docs/memory/workspace/site-keeper-row.md, docs/memory/workspace/site-keeper-permission-kept.md, docs/memory/workspace/site-keeper-plan-question.md
