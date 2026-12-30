---
name: site-keeper-gateway-mark
description: The header X-Pinegrap-Actor on the Site keeper's own calls to the gateway, its extra allowance beside the licence's day, and how it goes on while the day's hold stops everybody else
module: ai_quota
---

## Which calls carry the mark?
- `X-Pinegrap-Actor: site-keeper` goes on `POST /v1/chat/completions` and `POST /v1/search` of the Site keeper's own job, and on no other call: the gateway takes those from `site_keeper.extra_tokens` first.
- It is read from the site's own rows alone: the request and its job both belong to `PG_SITE_KEEPER_ID`. Nothing a request, a message, a tool's argument or a model's answer carries can set it.
- A person's own question on a job's card, a workflow's AI box and any other job carry none, also when the keeper's step set them off.

## What is its day?
- Its share of `daily_tokens` plus `site_keeper.extra_tokens`, for Pinegrap AI alone. Without the field the day is the share, as before.

## What happens when the shared day is spent?
- Everybody waits until the renewal; the keeper goes on while `extra_used` is under `extra_tokens`. A spent month stops it too.

Related: docs/memory/workspace/site-keeper-allowance.md, docs/memory/workspace/workspace-ai-allowance-asked-again.md
