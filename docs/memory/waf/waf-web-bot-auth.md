---
name: waf-web-bot-auth
description: Web Bot Auth in the firewall: an AI agent proven by its request signature (RFC 9421, Signature-Agent, stored key directories), its verdicts, what verified gives, replay
---

## How does the firewall recognise a signed AI agent?
- By its HTTP Message Signature (RFC 9421) with the `web-bot-auth` tag, beside the address lists of `waf-ai-bots-ranges.md`. Built against draft-ietf-webbotauth-httpsig-protocol-01 (29 October 2026), which holds the key directory too. ChatGPT's cloud browser sends a plain Chrome user agent, so only the signature tells it from a person.
- `waf_signature_agents()` lists the agents: `https://chatgpt.com` (developers.openai.com/commerce/agent-access) and `https://agent.bot.goog` (Google-Agent, a part of its requests, experimental). The address in a visitor's `Signature-Agent` is compared with it and never fetched.
- Not listed: Amazon Bedrock AgentCore, which signs whatever its customers' programs ask for. Anthropic and Perplexity had no key directory on 2026-12-24.

## Where are the keys?
- `waf_bot_ranges`, provider `signature-<id>`, keys as JSON in `prefixes`. Every reader of the table asks for a row by its name, so no key is read as an address: keep it so.
- `pg_waf_refresh_ai_ranges()` fetches them with the address lists, without following a redirect. A failed or empty answer keeps the old keys; the RFC's public test key is dropped. OpenAI changes its keys every few days.
- Google's key ids are not the thumbprint the draft asks for, so a key is found by its `kid` or its thumbprint.

## What are the verdicts (`waf_signature_verdict()`)?
- `verified`: listed agent, key valid now, ed25519, the tag, `@authority` and the agent's own `signature-agent` covered, the site's own host (`config.hostname`, www or not), at most 24 hours long, a minute for the clocks.
- `unfit`: the listed agent's known key does not fit. Never refused and no offence, in either mode: a proxy may have changed the request, and a wrong signature brings nothing. The request goes on as without the header, so a "ChatGPT-User" name still meets the address check.
- An `unfit` signature leaves one row in the firewall log, once an hour for each agent, action `log`, category `system`, without points (`waf_signature_unfit_log()`); `pg_waf_log_matched_text()` says it in the panel's language.
- `unknown`: everything else (unknown key id, out of time, keys older than 30 days, a component not built, no sodium): judged as without the header.
- Built: `@authority`, `@method`, `@path`, `signature-agent`. IIS decodes the path, so a path with a space or a non-ASCII byte is not built.
- The signature is checked under the host the server saw, then once under the stored host name, for a proxy that rewrites www. A proxy that changes the method or the path leaves a real signature `unfit`.

## What does verified give?
- What a fetcher verified by its address gets (no rate limits, counted as ChatGPT-User; Google-Agent is not counted), under "Allow AI Assistant Fetchers" and "Verify bots". No country rule is lifted: `waf_signed_agent()` tells the two proofs apart.
- It never speaks for an attack tool, a bad bot, a training crawler, another bot's name or a name in Blocked Bots (`waf_signature_applies()`); the attack scan runs as ever.
- The verdict is the request's and is not written to `waf_ip_reputation`.

## Is a repeated request (replay) caught?
- No. Inside its time window the same signature verifies again: catching it needs a record of every nonce, written and checked on each signed request, and the draft leaves that to the site. A copy works only on this host, for the same method and path when they are covered, and gives no more than the relief above.

Related: docs/memory/waf/waf-ai-bots-ranges.md, docs/memory/waf/waf-ai-training-crawlers.md
