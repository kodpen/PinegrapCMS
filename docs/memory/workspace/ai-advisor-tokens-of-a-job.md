---
name: ai-advisor-tokens-of-a-job
description: The advisor's tokens of a job's calls (usage.advisor_tokens): where the job keeps them without a column, and where its record and the API show them
---

## Which field names them?
- `usage.advisor_tokens` of a chat answer: a whole number, outside `prompt_tokens`, `completion_tokens`, `total_tokens` and the licence's daily tokens. No field (another provider, an older gateway) reads 0 and shows nothing; nothing is estimated.
- `ws_ai_usage_tokens()` gives it as `advisor`, held to the range of the others. Every reader takes the figures by name (`ws_ai_usage_add()`, `ws_model_test_spend()`, the look rounds of `ai.php`); none may sum the whole array.
- "Advisor today" on the licence card is another figure, the day's of all the licence's sites: `licence-card-campaigns.md`.

## Where does a job keep them?
- Architect (2026-12-31): no schema; the figure sits on the request's item in the job's log, and a request outside a job keeps none. It is never added to a request's or job's tokens, a budget, a ceiling or the day's count.
- While a request works its calls add up in the job's config, `advisor_tokens` {request id: tokens} (`ws_assist_advisor_add()`, through `ws_assist_config_change()`): a request's calls run in several processes, and `ai_state` is written over between them.
- When the request ends, `ws_assist_request_tokens()` puts its sum on the item's log line as `advisor` (`ws_assist_advisor_put()`, written only over the log it read, so a line added meanwhile stays). The line is the one that shows the item's tokens: its record_read line, else its first.
- A later request of the same item replaces the line's figure, as it replaces the item's tokens. A line without any has no `advisor` key.
- The job's sum is the config's, so it holds every request: a second reviewer's, and one that belongs to no item, are in the sum and on no line. The lines may add up to less than the sum.
- A folded line and skipped records in a row add up their lines' figures.

- The functions are in `assist_advisor.php`, with `ws_assist_config_change()`: a screen that loads only a part of the module (`parts.php`) loads what `ws_ai_usage_add()` reaches, and not the large `assist_jobs.php`.

## Where are they shown?
- Job record: "Advisor: 41,000 tokens" under the figures (`.wsf-assist-advisor`), and "Advisor: 24,000" under a line's tokens (`.wsf-assist-line-advisor`); both only above 0. The sum grows while the job works.
- `GET /workspace/assist-jobs/{id}`: `tokens.advisor` and `log[].advisor`, 0 where none.

## What is not verified?
- A real answer of the gateway: tried with a stand-in answer only, before its release with the field was live.

## Tests
- `test_workspace_ai_usage_tokens_advisor`, `test_workspace_flow_assist_record_advisor_*`, `test_workspace_flows_canvas_run_draws_the_job_record`.
