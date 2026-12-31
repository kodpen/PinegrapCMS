---
name: pinegrap-ai-research-writing-steps-3
description: RW2b of the plan pinegrap-ai-research-writing in words: the field of a chat answer that names the advisor's tokens, where a job keeps them and where its record shows them
---

## Which field names the advisor's tokens of one call?
- `usage.advisor_tokens` in the answer of `POST /v1/chat/completions`, beside `prompt_tokens` (Pinegrap AI document 1.4.0, told by the platform on 2026-12-31; in its code, not yet live).
- A whole number: the advisor's input and output tokens of that call, cached ones counted in full. 0 when the advisor was not asked.
- It is outside `prompt_tokens`, `completion_tokens` and `total_tokens`, and outside the licence's daily tokens.
- No field at all: a gateway before that release, or another provider. Nothing is shown then, and nothing is estimated.
- `ai.advisor_tokens` of the licence answer is another figure: the day's sum of all the licence's sites (`workspace/licence-card-campaigns.md`).

## What is decided?
- Architect (2026-12-31): no schema. A job keeps the figure where it keeps a request's tokens, on the request's item of its log; a request outside a job keeps none.
- The figure is never added to a request's or a job's tokens, to a budget, a ceiling or the day's count: the gateway counts it apart, and so does the record.
- A step that finds it cannot be kept without a column stops and asks the architect.

## What does the step build?
- `ws_ai_usage_tokens()` gives a fifth figure, `advisor`, held to the same range as the others; an answer without the field gives 0.
- The calls of a request add it up, and `ws_assist_request_tokens()` puts the sum on the request's item beside its tokens.
- The job record (`workspace/workspace-flows-assist-record.md`): the item's line says it after its tokens, a folded line carries its records' sum, and one line under the figures reads "Advisor: 41,000 tokens". All three only where the sum is above 0.
- The job read of the API carries it beside the tokens it already gives (`workspace/workspace-flows-assist-job-read.md`).
- New words get their Turkish and the German, Spanish and French packs in the same PR.

## How is it tried?
- Tests, red first: an answer with the field, with 0, without it, with an odd value; a request of two calls; a job of two requests; a folded line; the record with and without the figure.
- Screen check: the job record in the run view, light and dark, at 420 and 390 px, with the figure and without it.
- With a stand-in answer until the gateway's release is live; one real call on dev once the platform says so, its count written into `workspace/licence-card-campaigns.md`.
