---
name: site-keeper-licence-answer
description: What the licence's daily answer may carry for the Site keeper: ai.unattended_stop, the model versions that must not run unattended, and how the site compares them (site_keeper_model.php)
---

## Which field does the service send?
- In the answer of `GET /license`, inside the block `ai`: `unattended_stop`, a list of names, e.g. `["vendor-model-2026-10-01"]`.
- Architect (2026-12-27): absent changes nothing; an empty list clears what was kept; a value that is no list of short texts (1 to 190 characters, 500 at most) is ignored whole. It stops and never starts anything.
- The name stands in one constant, `WS_KEEPER_MODELS_FIELD`. Kept as the row `ws_site_keeper_models_stopped` of `config_text` whenever a licence answer is read (`ws_ai_quota_keep()`). Told on 2026-12-30: the gateway sends it in every answer as a list, empty for now, from its next release.

## What is compared?
- Architect (2026-12-27): only a site's own connected models. Pinegrap AI is not asked for its version, and nothing is compared for it.
- A name counts as a whole, without regard to case: the model the assistant is set to, and the version in the `model` field of its last answer to the keeper (`ws_keeper_model_answered()`).

## What happens on such a version?
- No duty starts, a run under way is cut before its next turn, tool or write (`model` in `ws_keeper_job_stop()`), and neither is a failure of the duty. One mail a version, not one a day. The screen's sentence: `ws_keeper_model_said()`.
- The site learns a version from an answer alone, so a keeper that stands still would never hear of a new one: a day after the last answer one run may begin, and it is cut before any tool while the name is the same. Its first turn counts on the share.
- An assistant set to the faulty name itself is not let begin.

## What does the site send with its check?
- The field `keeper` (`site-keeper-seen.md`): `active` (bool), `runs` (a count) and, only where a person turned it on, `notify` (the "Report to" addresses). No name, no text, no record.
- The service keeps `notify` for one thing: a mail to those addresses when the site was silent for six hours. An empty list means forget them, and the site sends it until an answer 200 took it. A field left out changes nothing.

## What was not tried?
- A real answer of the service, and a real provider's `model` field.

Tests: `tests/site_keeper_second_test.php`.
Related: docs/memory/workspace/workspace-ai-token-counter.md, docs/memory/workspace/site-keeper-allowance.md
