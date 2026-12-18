---
name: language-redirect-hunt
description: Second hunt of the automatic language redirect (2026-12-18): a page shown at a short link's address now keeps that address in the other languages; what read clean
module: language_redirect
---

## What was fixed?
- A page shown at a short link's address (`/promo`, a QR code or a printed campaign) was never redirected with "Every page of a design", and its language switcher sent "English" to the English home page `/en/` instead of the page.
- Cause: `pg_tr_prefix_path()` prefixes only an address whose first segment is a page name; a short link's name is none, so the redirect saw no target and the switcher fell back to the language's home.
- Now the router defines `PG_SHORT_LINK_ADDRESS` (the requested address without the site's path and prefix) when it shows a page, product group or product through a named link, and `pg_lang_short_link_path()` gives `/en/promo` for it. The router cuts the prefix before the link lookup, so `/en/promo` answers with the same page in English.
- Not for a link opened once (a second request finds it spent: the redirect and the switcher keep the old behaviour) nor for a token address (kept out of every later address). A timed link is prefixed; the gate checks its time on `/en/promo` too.
- Links on the page to the link's own address get the prefix too (`pg_tr_rewrite_links()`). Test: `tests/language_redirect_test.php`.

## What read clean?
- Everything listed in `language-redirect-choice-cache.md` (first hunt the same day), and in this one:
- Only source-language addresses are redirected, never a `/en/…` one, so two languages cannot send a visitor back and forth; a chosen language in `pg_language` that is no longer served is ignored.
- Query string, campaign tags, the offer code `o`, the affiliate code `a` (`pg_referral_arrival()` sets the same values twice) survive the 302; the home page `/` goes to `/en/`, an item address (`/blog/post`) to `/en/blog/post`.
- A renamed page: the redirects table answers before get_page.php, and the following GET keeps the outside Referer, so the new address is redirected as a first page.
- Files, `robots.txt`, `sitemap.xml`, the software directory and the external API never reach the hook; `/index.php` is a file and stays.
- A page in a private, guest or registration folder is redirected first, then its own gate asks for the sign-in in the target language.
- A non-designed page, the panel's staff, POST and HEAD requests, frames and XHR are left alone; every answer of a page the hook may redirect carries the session's no-store, and the page cache stores none.

## What was left?
- A feed (`?rss=true`) or calendar file asked by a reader with a browser's user agent on a source page is redirected with "Every page of a design" and gets the translated feed; no fault seen, so left.
