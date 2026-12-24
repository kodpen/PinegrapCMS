---
name: waf-web-bot-auth
description: Web Bot Auth in the firewall: an AI agent proven by its request signature (RFC 9421, Signature-Agent, stored key directories), its verdicts, what verified gives, replay
---

## How does the firewall recognise a signed AI agent?
- By its HTTP Message Signature (RFC 9421) with the `web-bot-auth` tag, beside the published address lists of `waf-ai-bots-ranges.md`. Built against draft-ietf-webbotauth-httpsig-protocol-01 (29 October 2026).
- Only agents listed in the code are looked at. The address in a visitor's `Signature-Agent` header is compared with that list and never fetched.
- There is no HTTP in `waf.php`: the key directories are fetched by `pg_waf_refresh_ai_ranges()` with the address lists.

Related: docs/memory/waf/waf-ai-bots-ranges.md, docs/memory/waf/waf-ai-training-crawlers.md
