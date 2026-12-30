---
name: pinegrap-ai-research-writing-platform
description: RW0 of the plan pinegrap-ai-research-writing: what is asked of the gateway ai.pinegrap.com, the proposed search endpoint, the advisor's fields in the licence answer; what reading its code answered
---

## What is this?
- The questions and proposals for the platform's developer. The gateway is not in this repository: a site calls it (`WS_AI_ENDPOINT`) and shows what it answers (`workspace/workspace-ai-token-counter.md`).
- Everything here is a proposal until the platform's developer has answered; the answers replace this text. Handed to the platform's side on 2026-12-30.

## Which search endpoint is proposed?
- Request: `POST /v1/search`, the licence key as on the other calls. Body: `query` (words, at most 200 characters), `language` and `country` (optional), `count` (8 by default, 10 at most).
- Answer 200: `results`, a list of `title`, `url` (https), `snippet` (plain text, about 300 characters), `published` (optional date).
- Refusals: 403 search is not in the licence; 429 the day's allowance is used up, with `resets_at`; 422 an empty or too long query.
- The gateway fetches no page for a site: reading a found page stays on the site.
- Counting: the gateway decides whether a search counts as tokens or as a count of its own, and says it in the `ai` block of `GET /v1/license`, for example `searches_daily` and `searches_used`.

## What did reading the gateway's code answer?
- Read on 2026-12-29, not run, and the running service was not compared with the code read.
- It keeps no sessions of an agent at the provider: it reads that agent's model, effort and instructions and makes plain message calls. So nothing else set on that agent reaches a site: no advisor switched on there, none of its tools, no tool's approval.
- The advisor is the gateway's own, offered on some kinds of work and a few times a licence a day. Its tokens are kept apart and do not eat the licence's daily tokens.
- Reading the product's documentation is the gateway's own. There is no web search.

## What is still asked?
- The search endpoint above.
- Fields in the licence answer for the advisor's questions and tokens of the day, for example `advisor_used`, so that the panel shows them apart (RW2).
- Whether the running service is the code that was read.

## What stands until it is answered?
- Owner (2026-12-29): no advisor in the service's instructions and none switched on at the provider. The gateway adds its own line where it offers the advisor; a block in the instructions would claim an advisor on calls that have none.
- Commands, files and search stay off at the provider. A search or a stranger's page read there would pass the site's guards unseen: a job that read a stranger's words would not wait for a person, and nothing would be counted.
