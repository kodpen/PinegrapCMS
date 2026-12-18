---
name: language-redirect-choice-cache
description: The automatic language redirect's remembered choice (pg_language cookie) and the page cache: a language switch is never answered from a stored copy; what the 2026-12-18 hunt of the redirect read clean
module: language_redirect
---

## How is a visitor's choice of language remembered?
- `pg_lang_redirect_page()` (get_page.php) sets the `pg_language` cookie for a year when the Referer is a page of this site in another language than the page asked for (the language switcher, any link between `/en/…` and the source pages).
- On the first page of a later visit the cookie wins over the browser's languages and the country (`pg_lang_redirect_decide()`, reason `choice`).

## Why does the page cache let a language switch through?
- The router answers a stored copy before get_page.php runs, so the hook never set the cookie. With "The home page only" (the default) every source page and every `/en/…` page can be stored; with "Every page of a design" the `/en/…` pages can.
- Symptom before the fix: a visitor on `/en/about` who switched back to `/about` was sent to `/en/` again on their next visit.
- Now `pg_page_cache_lookup()` returns bypass `language_switch` when `pg_page_cache_language_switch()` holds: redirect on, Referer an own page in another language (`pg_lang_referer_language()` with '' for the source), and the cookie not naming the language asked for (`pg_lang_switch_unremembered()`).
- A cookie that names no served target stands for the source: the router has no source code. Once the cookie is set the same switch is served from the cache again.
- A CDN in front of the site still answers its own copy; only Pinegrap's file cache is covered.
- `page_cache.php` loads `language_redirect.php` for this (pure functions only, no `lang()`); `pg_lang_prefix_pairs()` parses `config.translation_prefixes` for both the router and `pg_tr_prefix_map()`.
- Tests: `tests/language_redirect_test.php`.

## What did the 2026-12-18 hunt read clean?
- Accept-Language: q weights (q=0, junk q, q>1 capped), the written order on ties, malformed tags, wildcard, 512-byte and 20-tag caps; region, script and alias fallback (`language-redirect-matching.md`).
- Only a GET top-level document from a person's browser (Sec-Fetch-Dest, XHR, `IS_BOT`, `waf_classify_bot()`), not staff, not an address in a language directory, not a visit already moving inside the site (own Referer; the default Referrer-Policy keeps the path on the same origin).
- The target is `URL_SCHEME . HOSTNAME` plus the prefixed path and the query: the host never changes. The 302 carries `Cache-Control: private, no-store` and `Vary: Accept-Language, Cookie`; a page it may answer for is `personal_language_redirect` in the cache gate.
- Fallback only for a visitor who gave a language or country the site does not serve, and only while that language is served. The save keeps the mode and scope to their choices and the fallback to a served language; a list value is refused by `pg_settings_refuse_lists()`.
