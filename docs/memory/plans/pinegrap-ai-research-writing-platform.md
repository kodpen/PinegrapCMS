---
name: pinegrap-ai-research-writing-platform
description: RW0 of the plan pinegrap-ai-research-writing: what is asked of the gateway ai.pinegrap.com, the proposed search endpoint and how an advisor's tokens are counted apart; proposals, not fixed
---

## What is this?
- The questions and proposals for the platform's developer. The gateway is not in this repository: a site calls it (`WS_AI_ENDPOINT`) and shows what it answers (`workspace/workspace-ai-token-counter.md`).
- Everything here is a proposal until the platform's developer has answered; the answers replace this text.

## Which search endpoint is proposed?
- Request: `POST /v1/search`, the licence key as on the other calls. Body: `query` (words, at most 200 characters), `language` and `country` (optional), `count` (8 by default, 10 at most).
- Answer 200: `results`, a list of `title`, `url` (https), `snippet` (plain text, about 300 characters), `published` (optional date).
- Refusals: 403 search is not in the licence; 429 the day's allowance is used up, with `resets_at`; 422 an empty or too long query.
- The gateway fetches no page for a site: reading a found page stays on the site.
- Counting: the gateway decides whether a search counts as tokens or as a count of its own, and says it in the `ai` block of `GET /v1/license`, for example `searches_daily` and `searches_used`.

## What is asked about the advisor?
- How the gateway reaches the model: by sessions of an agent kept at the provider, or by plain message calls with its own instructions. With the second, a switch on that agent reaches no site.
- Which use it adds to the licence's `used`. An advisor's tokens stand in a thread of their own and in the session's total, at the advisor model's price.
- Whether its reader of events passes the advisor's thread (created, advice received, idle, ended) without taking it for the agent's end or answer.
- Whether the licence answer can carry the advisor's tokens in a field apart, for example `advisor_used`, so that the panel shows them apart.
- Whether it answers a tool's approval when the provider asks for one. If not, no tool of the agent may be set to ask: such a session would wait for nobody.

## What stands until it is answered?
- Owner (2026-12-29): no advisor in the service's instructions and none switched on.
- Owner (2026-12-29), set by him at the provider: the agent may read pages of the product's and the maker's own addresses alone, so that the instructions' line on `llms.txt` works. It must run without asking, never in a mode that can wait for an approval: such a call would wait for nobody.
- Commands, files and search stay off there. Commands and files run in an empty container that holds nothing of a site. A search or a stranger's page the model reads there passes the site's guards unseen: a job that read a stranger's words would not wait for a person, and nothing is counted.
- Not tried: whether the gateway carries that tool's events, and whether a site's request reaches the agent's newest version or a fixed one.
- Read in the provider's documentation on 2026-12-29, to be tried and not relied on: an advisor is consulted by the agent's first thread alone, a failed consultation does not fail the turn, and its advice cannot be read by the caller.
