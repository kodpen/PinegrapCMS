---
name: page-cache-gate
description: Anonymous page cache gate (PR #1382): PAGE_CACHE_TTL, which page answers a CDN or proxy may keep, the pg_nc marker, bypass reasons, the header callback slot
---

## What does it do?
- `includes/fn/page_cache.php`. `PAGE_CACHE_TTL` in `data/config.php` (Features, Page Cache; 30-3600 s, default 120) is the lifetime; missing or 0 = off, and then nothing changes. A config line, not a column: known before any query.
- `get_page.php` calls `pg_page_cache_apply()` just before `echo $content`. A cacheable answer gets `Cache-Control: public, max-age=0, s-maxage=<ttl>`, `Vary: Accept-Encoding`, no `Set-Cookie`/`Pragma`/`Expires`, `var software_token = ""`; a session this request started is destroyed at shutdown.
- While on, every page answer says `X-Pinegrap-Cache: cacheable` or `bypass`; `; reason=<reason>` only for staff (toolbar or role < 3): it tells what the page runs and the session holds.

## When is a page not cacheable (reason)?
- In this order (`pg_page_cache_decide()`): `off`, `method` (not GET/HEAD), `status` (not 200), `query` (a `?` in `REQUEST_URI` or a `$_GET` key but the router's `page`; let through: a public record's own address, `page-cache-record-address.md`, an event's, and a feed's, `page-cache-feeds.md`),
- then `not_html` (PDF/iCal), `toolbar` (staff), `access` (not public), `mobile` (`MOBILE` on: no Vary on User-Agent), `maintenance`, `marker` (`pg_nc`), `signed_in` (a sign-in cookie), `session`, `set_cookie` (any cookie but the session's), `token` (the CSRF token still in the HTML: forms, CAPTCHA, cart/account widgets), `personal_<why>`.
- `session`: `pg_page_cache_session_anonymous()` allows only `software.{token, device_type, audience_visit, visitor_id, http_referer, tracking_code, affiliate_code, utm_*, cookie_id, wishlist_cookie, visit_start_timestamp}` (old), `last_calendar_view_url` (`page-cache-starter-sites.md`), `lead_journey` (`page-cache-consent-answer.md`) and an unsent form's CAPTCHA (`page-cache-record-address.md`).
- Sign-in, order, currency, offer code, notices, guest, `software.urls` all bypass; so does a key added later.
- `personal_*` comes from `pg_page_cache_personal($why)`: `php_region` (PHP regions, `custom_php` block), `dynamic_region`, `language_redirect` (a page the first-visit redirect may answer for), `crawler` (`pg_consent_inject()` drops the notice for `IS_BOT`), `wishlist` (Favourites widget), `calendar`, `calendar_back`, `teaser` and `viewer` (a feed); a new visitor-dependent renderer calls it.

## Why is a consent choice no bypass?
- One page for every answer; the browser reads the cookie: `page-cache-consent-answer.md`.

## What is pg_nc?
- Lifetime and path of the session cookie (`session_get_cookie_params()`), Lax, Secure on https, readable by script; 1 or 2 (`page-cache-back.md`); set while the session is not anonymous, cleared when it is again, at header-send time, so the POST/redirect that fills a cart or signs in carries it. A CDN or proxy passes requests with it. Listed as necessary in `pg_consent_catalogue()` while the cache is on.

## What is the header callback trap?
- `header_register_callback()` keeps one callback; a second call silently replaces the first (`pg_tr_define_from_request()`, init.php ~870, registered one first). Use `pg_header_callback_add()`, never `header_register_callback()`.

## What is lost on a CDN hit?
- `init_tracking()`, record views, the perf log, the WAF (bans, country rule). Stale content up to the TTL; a purge reaches no CDN.
- Setting on, CDN or not: a new visitor's session is dropped on each cacheable page, so visitor rows use the 30-minute IP match, an IPv6 visitor's by its digest (`visitors/visitor-counter-dedup-key.md`).
- Sessions personal before the switch-on lack `pg_nc` until their next origin answer (a CDN copy once).
- Fail-closed cost: `software.urls` or an empty `software.liveforms` keep the session personal for the visit; an auto dialog no longer (#9805); `/` with the language redirect never caches.

Related: page-cache-decisions.md, page-file-cache.md, page-cache-invalidation.md
