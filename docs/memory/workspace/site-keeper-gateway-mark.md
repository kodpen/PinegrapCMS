---
name: site-keeper-gateway-mark
description: The header X-Pinegrap-Actor on the Site keeper's own calls to the gateway, its extra allowance beside the licence's day, how it goes on while the day's hold stops everybody else (#23668)
module: ai_quota
---

## Which calls carry the mark?
- `X-Pinegrap-Actor: site-keeper` goes on `POST /v1/chat/completions` and `POST /v1/search` of the Site keeper's own job, its second check included, and on no other call: the gateway takes those from `site_keeper.extra_tokens` first and does not show them in `used`.
- It is read from the site's own rows alone: the request and its job both belong to `PG_SITE_KEEPER_ID` (`ws_keeper_gateway_is()`, set around one step by `ws_ai_step_as_own()`). Nothing a request, a message, a tool's argument or a model's answer carries can set it.
- "Run now" is marked: the job is the keeper's. A person's own question on the job's card, a workflow's AI box and any other job are not.
- A `pg_ai_chat()` call made inside the keeper's step is unmarked unless it says `own_run`: only the reading of a news source does. A new caller that does so is named in the test.

## What is its day?
- Its share of `daily_tokens` plus `site_keeper.extra_tokens`, for Pinegrap AI alone (`ws_keeper_allowance()`). Without the field the day is the share, and everything is as before the field.

## What happens when the shared day is spent?
- Everybody waits until the renewal; the keeper's requests are still claimed while `extra_used` is under `extra_tokens` (`ws_keeper_hold_passes()`), and a refusal of somebody else leaves its waiting requests open.
- A refusal of the keeper's under that hold closes the keeper's requests alone. The row `ws_ai_allowance_hold` keeps `extra` (what was left at that refusal, so it is not asked with the same again) and `wait` (its own pause after a failed call, which never shortens everybody's hold).
- A spent month stops the keeper too.

## When has a run of its used up its tokens?
- The day is spent and `ws_keeper_extra_lasts()` says no: nothing is left, or no more than at its own last refusal. Both the making tools (`ws_assist_made_day_spent()`) and a failed request (`ws_assist_request_failed()`) ask it, so an ordinary failure beside a spent day counts as a failure.

Tests: `tests/site_keeper_gateway_test.php`, `tests/site_keeper_allowance_test.php`.
Related: docs/memory/workspace/site-keeper-allowance.md, docs/memory/workspace/workspace-ai-allowance-asked-again.md
