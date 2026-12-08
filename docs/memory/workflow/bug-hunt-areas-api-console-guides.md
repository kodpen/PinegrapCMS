---
name: bug-hunt-areas-api-console-guides
description: Bug hunt of API Documentation (includes/api/console_view.php) and the Application Access connection guides (app_guides.php): what it fixed, what read clean, what was left
---

## Which area did this hunt read?
- `includes/api/console_view.php` (Conventions, endpoint blocks, events, errors, the Try it script shared by Settings › API Documentation and the console at integration.php/docs), `includes/api/app_guides.php` (the guides of the Connect tab and step 3 of New application), with `api_docs.php`, `includes/api/console.php`, `app_drawer_view.php` and the router's value checks read only. Tests: `api_console_*_test.php`, `api_app_guides_test.php`.

## What did it fix?
- API Documentation printed "default" with nothing after it on the five switches that are off unless sent (prototype links `revoked`, `allow_comments`, `approval`, `publish_rule`; comments `resolved`): `h(false)` is ''. `api_console_default_note()` writes true or false.
- Step 3 of New application (and its "Connecting another way?" guides) showed `curl -u APPLICATION_KEY:SECRET_KEY …` under "only the secret is left to fill in", though the key is in step 1. `api_app_connect_step()` now passes the guides through `api_app_guides_with_key()`; the edit drawer already filled `dg_curl` in its script.

## What read clean?
- Escaping of every schema text, event and code row; the Try fields (ids, types, list and object parsing, path placeholders: every `{name}` in a route's path has its path parameter, and no GET route has body parameters, so the curl line never adds `-d` to a GET); the rate-limit, Retry-After and X-Request-Id lines; the conventions' figures (Idempotency-Key 64, 120 a minute) against the code.
- The guides: each MCP client's snippet and key names, the console guide's host from the site address, guide fit and the starting points' guides.

## What was left, and why?
- The public console (`includes/api/console.php`, not this hunt's files): a key or secret typed with a character outside Latin-1 makes `btoa()` throw before the request, so Connect stays disabled with no message. Rare (keys are ASCII); not fixed here.
