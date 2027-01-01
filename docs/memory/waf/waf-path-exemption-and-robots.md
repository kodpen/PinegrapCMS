---
name: waf-path-exemption-and-robots
description: Firewall "Excluded paths": what an entry is matched against (the running script; a page address from the site's root), what it skips; robots.txt, .well-known/, health.php skip the bot policy.
---

## What does an excluded path skip, and what never?
- `waf_run()` asks `waf_list_gate()`: the allow list (served), the hand-written block list (refused, logged as `ip-list`), then `waf_is_excluded()` (#15933). An excluded path skips the bot policy, the country restriction, every rate limit and the signature scan; a blocked address is refused there too, as the ban shield does. A caller the block list would cover goes on the allow list.
- Architect (2026-12-17): lists before the exclusion; the inspections stay skipped (payment returns and licence endpoints: few addresses, often, a library's user agent).

## What does the exemption look at?
- `waf_is_excluded()` DISCARDS the query string and matches only the path. The query is the caller's to write, so a feed is exempted by its path, never by `?rss=true`.
- The path is the script the server runs (`waf_exclusion_path()`): `SCRIPT_NAME`, already decoded, dot segments resolved, PATH_INFO split off. PATH_INFO is the caller's too (#953, #1202).
- Only a `router.php` request (a page address, or the IIS rewrite) is matched by its request path: query removed, decoded once, `\` as `/`, cut at the first `.php` segment; a `.`/`..` segment matches nothing (`waf_request_path_decoded()`).
- The API exemptions use the same rule (`waf_names_script_in()`). Tests: `tests/waf_exclusion_test.php`.

## How is an entry matched with a page address?
- Architect (2027-01-01): on a `router.php` request an entry that begins with "/" is matched from the start of the path, counted from the site's root, as an exclusion names what the caller cannot add (`waf_excluded_path_covers()`). In a subfolder the folder is taken off first; the entry may be typed with it or without.
- It covers all that begins with it, as before: `/shop` covers `/shopping`, `/shop/` does not; case does not count; `/` alone covers every address.
- An address with a doubled slash in front is inspected. A translated address (`/en/odeme`) needs its own entry.
- Architect (2027-01-01): an entry without a leading "/" is matched as before, so working sites do not break; the help line recommends the "/".
- The match with the running script is the same for both: payment returns go through it.

## What happens to an exclusion written after a script name?
- It matches nothing: `integration.php/products` names PATH_INFO, which is not part of the path. Exclude the script name (`integration.php`).

## Which paths are always served?
- `waf_path_is_always_served()`: `/robots.txt` and `/.well-known/` are exempt from bot policy and the country restriction, only when `router.php` runs, which alone answers them (`tests/waf_always_served_test.php`).
- A crawler refused `robots.txt` cannot learn the rule.
- `.well-known/` carries ACME renewal: blocked, the certificate expires silently.
- Bot policy only: the IP lists and rate limits still apply.
- `health.php` (uptime monitors) gets the same bot-policy and country exemption through `waf_is_health_request()`, which asks the running script, never the path: `/x/health.php/y` handed to `router.php` must not carry it. See `docs/memory/platform/maintenance-mode-health.md`.
- `connect_client.php` (the OAuth client document) the same, by `waf_is_client_metadata_request()` (#1829): its fetcher is a library run wherever the service is.

## Which endpoints skip the bot policy?
- The credential-checked ones, not `api.php`: `waf-bot-policy-credential-endpoints.md`.

## Which feed readers are good bots?
- Feedly, Inoreader, Feedbin, NewsBlur, Miniflux, Netvibes, The Old Reader, FeedFetcher: real subscribers.

Related: docs/memory/visitors/robots-txt-disallow-rules.md, docs/memory/waf/waf-bot-policy-credential-endpoints.md, docs/memory/waf/waf-country-restriction.md, docs/memory/api/external-api-iis-environment.md
