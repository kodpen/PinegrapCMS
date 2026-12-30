---
name: pinegrap-ai-research-writing-platform
description: RW0 of the plan pinegrap-ai-research-writing: what the gateway ai.pinegrap.com answered on 2026-12-30 (search, the advisor's fields, the running code) and what is still open
---

## What is this?
- The answers of the platform's side to what RW0 asked of the gateway. The gateway is not in this repository: a site calls it (`WS_AI_ENDPOINT`) and shows what it answers.
- The contract a step builds on stands in the topic files: `workspace/pinegrap-ai-gateway-search.md` and `workspace/pinegrap-ai-gateway-licence-fields.md`.

## What was answered on 2026-12-30?
- The search endpoint is opened as proposed: `POST /v1/search`, a call of its own. The search behind it is the model provider's own, which gets the words, the language and the country and never the site's name.
- The advisor's and the search's figures come in the `ai` block of `GET /v1/license` (RW2).
- The running service is newer than the code read on 2026-12-29: it reads the day's total from summary tables and answers while its record database cannot be reached, the `ai` block then absent as before. What the reading found still holds.
- The sentence proposed for the advisor's line was added as written.

## What did reading the gateway's code find?
- It keeps no sessions of an agent at the provider: it reads that agent's model, effort and instructions and makes plain message calls. So nothing else set on that agent reaches a site.
- The advisor is the gateway's own, offered on some kinds of work and a few times a licence a day. Its tokens are kept apart and do not eat the licence's daily tokens.
- The gateway adds a reading tool of its own to chat calls that carry tools (the keeper's too, not the page editor's). It opens pages of the vendor's own site, three a request at most, and leaves no trace in the answer: a site cannot see what was read (told 2026-12-30).
- Owner (2026-12-30, poll 657): "Yalnız belge sayfaları". That tool opens the documentation pages alone, no other page or subdomain of the vendor's site; given to the platform's side through the owner the same day, not live yet.
- No search of the provider runs inside a chat call. A tool a site sends is the site's own, whatever its name (told 2026-12-30).

## What is not live or not measured yet?
- On 2026-12-30 the endpoint and the new fields were written and not released; the owner says when they are out. Until then a site sees no `searches_daily` and offers no search, so a step may land before the release.
- Not measured: how long a search takes and how Turkish snippets read. The platform's side tries one real search after the release and reports both.
- Not answered: which other install used the licence on 2026-12-27 (calls that are in no row of the trial site); the platform's side looks it up.

## What stands whatever is answered?
- Owner (2026-12-29): no advisor in the service's instructions and none switched on at the provider. The gateway adds its own line where it offers the advisor.
- Commands, files and search stay off at the provider's agent. A search or a stranger's page read inside a job's call would pass the site's guards unseen: a job that read a stranger's words would not wait for a person, and nothing would be counted.