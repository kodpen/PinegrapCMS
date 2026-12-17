---
name: waf-path-exemption-and-robots
description: An excluded path skips the inspections, never the IP lists; waf_is_excluded() matches the resolved script path only; robots.txt, .well-known/ and health.php skip the bot policy.
---

## What does an excluded path skip, and what never?
- `waf_run()` asks `waf_list_gate()`: the allow list (served), the hand-written block list (refused, logged as `ip-list`), then `waf_is_excluded()` (#15933). An excluded path skips the bot policy, the country restriction, every rate limit and the signature scan; a blocked address is refused there too, as the ban shield does. A caller the block list would cover goes on the allow list.
- Architect (2026-12-17): lists before the exclusion; the inspections stay skipped (payment returns and licence endpoints: few addresses, often, a library's user agent).

## What does the exemption look at?
- `waf_is_excluded()` DISCARDS the query string and matches only the path. Matching the whole `REQUEST_URI` made the entire firewall skippable: anyone can put the pattern in a parameter. `/hesabim?foo=api2&q=' OR 1=1--` hit an `api2` exemption.
- So a feed cannot be exempted by `?rss=true`: exempt the path.
- The path is the script the server runs (`waf_exclusion_path()`): `SCRIPT_NAME`, already decoded, dot segments resolved, PATH_INFO split off. PATH_INFO is the caller's too: `/index.php/iyzico_callback` ran the sign-in screen exempt (#953). Cutting the address at its first `.php` segment was not enough (`/index.ph%70/…`, `/index%2ephp/…`, `/iyzico_callback/../index.php`); since #1202 the match uses `SCRIPT_NAME`.
- Only a `router.php` request (a page address, or the IIS rewrite) is matched by its request path: query removed, decoded once, `\` as `/`, cut at the first `.php` segment; a `.`/`..` segment matches nothing (`waf_request_path_decoded()`).
- The API exemptions use the same rule (`waf_names_script_in()`): the path is read only for `router.php`, so `/index.ph%70/integration.php/x` is not an API call (#1202). Tests: `tests/waf_exclusion_test.php`.

## What happens to an exclusion written after a script name?
- It matches nothing any more: `integration.php/products` or `oauth.php/token` named PATH_INFO, which is no longer part of the path. Exclude the script name (`integration.php`) instead; a bare script name is still matched against the running script.

## Which paths are always served?
- `waf_path_is_always_served()`: `/robots.txt` and `/.well-known/` are exempt from bot policy and the country restriction, only when `router.php` runs, which alone answers them: matched whatever ran, `/custom_form.php/.well-known/x` skipped both (`tests/waf_always_served_test.php`).
- Blocking `robots.txt` undermines itself: the crawler cannot learn the rule and keeps guessing.
- `.well-known/` carries ACME renewal: blocked, the certificate expires silently ninety days later.
- Bot policy only: the IP lists and rate limits still apply.
- `health.php` (uptime monitors) gets the same bot-policy and country exemption through `waf_is_health_request()`, which asks the running script, never the path: `/x/health.php/y` handed to `router.php` must not carry it. See `docs/memory/platform/maintenance-mode-health.md`.
- `connect_client.php` (the OAuth client document) the same, by `waf_is_client_metadata_request()` (#1829): its fetcher is a library run wherever the service is.

## Which endpoints skip the bot policy?
- The credential-checked ones (`integration.php`, `mcp.php`, `oauth.php`, `workspace_ical.php`, `feed.php`, `marketplace_webhook.php`, `workspace_guest.php`, `shipworks.php` while the sign-in throttle is on), not `api.php`: `waf-bot-policy-credential-endpoints.md`.

## Which feed readers are good bots?
- Feedly, Inoreader, Feedbin, NewsBlur, Miniflux, Netvibes, The Old Reader, FeedFetcher: each is a real subscriber; blocked, the feed silently empties.

Related: docs/memory/visitors/robots-txt-disallow-rules.md, docs/memory/waf/waf-bot-policy-credential-endpoints.md, docs/memory/waf/waf-country-restriction.md, docs/memory/api/external-api-iis-environment.md
