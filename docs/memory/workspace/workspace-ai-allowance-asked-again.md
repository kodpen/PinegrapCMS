---
name: workspace-ai-allowance-asked-again
description: The hold of a spent daily Pinegrap AI allowance is asked again before midnight: who asks, the floor of five minutes, when it is lifted, and which screens say why a question waits (#21783)
---

## Why?
- Symptom (#21783): the licence's daily allowance was raised, but the site kept `config.ws_ai_hold_until` until midnight, and only Pinegrap AI's "Try" lifted it. A question asked meanwhile in the Assistant column said "Working…", then "No answer yet."

## Who asks the licence again?
- `ws_ai_allowance_ask()` (`includes/workspace/ai_allowance.php`), one `GET /license` through `ws_ai_quota_refresh(true)`, so the settings row and the licence card show the fresh figure too.
- `ws_ai_kick()`, while a question waits under the day's hold: every screen that waits calls it, and the hourly job.
- `ws_talk_ai_spent()`, when a new line of a talk would be refused because the kept figure is at its limit. Without it a raised allowance was never learned there: no request is made, so nothing kicks.
- The Site keeper does not wait under the day's hold while it has an extra allowance.
- Never on the way to a screen that only opens.

## How often?
- At most once in `WS_AI_ALLOWANCE_ASK_EVERY` (300 s) for the site, counted from the refusal or the last asking: 12 calls an hour at most, however many questions wait.
- `config_text` row `ws_ai_allowance_hold` (JSON: `until`, `room`, `asked`, and the Site keeper's `extra` and `wait`: `site-keeper-gateway-mark.md`). `pg_config_text_claim()` takes the turn, so two screens at once make one call. The turn is spent also when the server does not answer.

## When is the hold lifted?
- Only the day's hold: `until` equals `ws_ai_hold_until`. The month's budget, a passing fault and any hold written later keep their own end.
- Only on an answer read now, and only when more is left than at the refusal (`room`). The gateway refuses a call that does not fit, so a site is refused with tokens left (9,984,104 of 10,000,000 in #21783): "used is under the limit" would lift the hold, be refused and close every waiting question.
- `room` is 0 when the licence gave no count at the refusal (the kept one is over 30 s old): an old count had more left than any raise brings, and the hold stayed until midnight (#23921).
- Lifted: the waiting questions run in the order they were asked. Spent again: the next refusal writes a new hold with its own `room`.

## Which screens say why a question waits?
- `ws_request_waits_line()` gives the label of `ws_ai_request_state()` (Claude's own line for its hold) while the hold lasts; also for a model assistant that waits out its provider's failure, and for a queued question while the same assistant runs another one (#21975); '' otherwise.
- Read by the Assistant column and every screen that mounts `pg_assistant_talk.js` (`waits` of `_open` and `_sync`), the Studio's Assistant tab (`waits` of a request) and a note's line; the note's row in the list says "Waiting" with the line as its tooltip.
- A channel, a direct conversation and a task read the state's label themselves.

## Tests
- `tests/workspace_ai_allowance_ask_test.php`.

Related: workspace-ai-allowance-refusal.md, workspace-ai-token-counter.md
