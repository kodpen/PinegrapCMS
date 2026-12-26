---
name: page-cache-forms-figures
description: Plan page-cache-forms, what it saves (trial of 2026-12-26): pages kept after each part on the 2,197 addresses, time and queries of a drawn and a kept page on two shops, the browser trial
---

## How many pages does each part add?
- The 57 starter sites installed anew, their sitemaps' 2,197 addresses, signed out, the values taken out of the marked forms by a throwaway gate. The first column repeats the figure of 2026-12-25 page for page.

| | Kept | Added |
|---|---|---|
| Today | 1,155 (53%) | |
| Add to Cart (FC2) | 1,491 (68%) | 336 |
| Site form with its CAPTCHA (FC3, FC4) | 2,103 (96%) | 612 |
| Public event at `?id=` (FC5) | 2,175 (99%) | 72 |
| Calendars (FC7), guest comment form (FC8) | 2,197 | 18, 4 |

- The six sites with none, after each of the three parts: Store 0, 36, 36 of 36; Boutique 0, 39, 39 of 39; Bookshop 0, 41, 41 of 41; Market 18, 61, 61 of 61; Charity 8, 38, 42 of 43; Events 3, 26, 30 of 31.
- For a visitor who answered the cookie notice: 0 today, 2,175 with FC11 (`page-cache-forms-consent.md`).
- The site form alone, without the cart form, gave 503 the day before; the 109 pages with both need both.

## What does a kept page save?
- PHP 8.3 with OPcache, four cores, the database on the same machine; medians, 14 pages of each shop.

| | Store | Market |
|---|---|---|
| Drawn | 34 ms, 101 queries | 19 ms, 65 queries |
| Kept | 2.6 ms, 9 queries | 2.3 ms, 9 queries |
| 16 visitors at once, drawn | 107 pages a second | 163 |
| 16 visitors at once, kept | 1,255 pages a second | 1,247 |
| The values' address | 5.6 ms, 15 queries | 4.7 ms, 15 queries |

- With a CAPTCHA question the address costs the same as with the token alone, and as much as the view beacon a kept page sends already. One call replaces the drawing of every page read before it.

## What did the browser show?
- Chromium on Store, the pages from the cache: a product went into the cart, the newsletter form was sent and confirmed, both with fetched values. They came 11 to 17 ms after the touch; on a real line it is one round trip.
- Without scripts and without the way of the rules file, the press ended on "your session expired": that way has to be there before the first form is kept.
- The question's block is 47 px high at 360 and 1,280 px.

## How is it measured again?
- `php tools/measure_page_cache.php`, on sites made as `platform/page-cache-starter-figures.md` says. PHP's built-in server keeps `data/config.php` in OPcache for two seconds: after a changed setting wait, or start it with `opcache.revalidate_freq=0`, else a small site is measured with the setting before. Empty `data/cache/page` too.
- A headless browser needs an ordinary user agent: its own name is a crawler's, and a crawler's page is never kept.
- Not tried: a real proxy, a slow line, a screen reader, Safari and Firefox, a provider's CAPTCHA.
