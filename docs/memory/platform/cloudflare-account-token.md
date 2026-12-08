---
name: cloudflare-account-token
description: Connections › Cloudflare "Check the token" accepts an account-owned API token: user/tokens/verify refuses it as unknown, so its zones' account verifies it (#14239, PR #14268)
module: cloudflare_connection
---

## How is an account-owned token checked?
- `user/tokens/verify` knows user tokens only and refuses an account-owned one (Manage Account › Account API Tokens) as unknown, code 1000, HTTP 401. Before #14239 the check stopped there, so such a token was refused with "Cloudflare does not know this token." although it reads zones, purges and edits settings alike.
- Now (PR #14268, fixing #14239): on `unknown` the zones are read with the token; a refusal there is "does not know"; zones found give the account (`pg_cloudflare_token_account()`: the one account all zones name, '' for none or two) and `accounts/{id}/tokens/verify` decides with the same verdict. No account: "does not know".
- Not checked with a live account-owned token: written from Cloudflare's documented answers.

## Which verify answer means what?
- `pg_cloudflare_token_verdict()`: `active`; `inactive` (known but disabled or expired: "Cloudflare knows this token, but it is not active."); `unknown` (HTTP 401 or a token-unknown code, `pg_cloudflare_token_rejected()`: "Cloudflare does not know this token."); `failed` (a missing permission, rate limit, no answer: `pg_cloudflare_answer_reason()`). Zones that answer empty keep "it reads no zone".

Tests: `tests/cloudflare_connection_test.php` (`test_cloudflare_token_verdict`, `test_cloudflare_token_account`).

Related: docs/memory/platform/cloudflare-connection.md, docs/memory/platform/cloudflare-tools-token-refused.md
