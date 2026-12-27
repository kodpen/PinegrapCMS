---
name: page-cache-starter-figures
description: Page cache figures per shipped template (2026-12-25): pages kept of the sitemap's addresses and what keeps the others out (site form, cart button, event address or calendar), and how to measure again
module: page_cache
---

## What does each line say?
- Template, pages kept / addresses in its sitemap: kept once the site form is gone, kept once the Add to Cart (or guest comment) form is gone as well, `?id=` and calendar pages. Measured 2026-12-25 (#21031), PHP 8.3, page cache on, signed out.
- All 57: 1,155/2,197: 503, 449, 90. What it means and what was decided: [[page-cache-starter-sites]].

## Which template keeps what?
- appstudio 5/26: 21, 0, 0; architecture 33/38: 5, 0, 0; bakery 18/57: 5, 29, 5; bikeshop 19/28: 4, 5, 0; bookshop 0/41: 12, 29, 0; boutique 0/39: 10, 29, 0; brewery 30/47: 3, 9, 5; cafe 1/23: 17, 0, 5; campsite 30/34: 4, 0, 0; carrental 6/26: 20, 0, 0.
- charity 0/43: 29, 9, 5; cityhall 39/48: 4, 0, 5; clinic 1/17: 16, 0, 0; construction 34/38: 4, 0, 0; courses 3/25: 15, 7, 0; coworking 27/46: 5, 9, 5; dealership 7/28: 21, 0, 0; drivingschool 33/37: 4, 0, 0; events 0/31: 22, 4, 5; ferry 25/29: 4, 0, 0.
- filmstudio 32/37: 5, 0, 0; florist 20/55: 5, 30, 0; forum 48/50: 2, 0, 0; gallery 33/58: 4, 16, 5; gym 19/30: 4, 7, 0; hello 10/11: 1, 0, 0; homeservices 28/37: 4, 5, 0; hotel 23/33: 4, 6, 0; launch 1/28: 18, 9, 0; law 1/26: 25, 0, 0.
- library 33/48: 7, 3, 5; magazine 15/37: 20, 2, 0; marina 34/44: 5, 0, 5; market 0/61: 27, 34, 0; museum 34/59: 5, 15, 5; music 29/48: 3, 11, 5; news 32/49: 14, 3, 0; pharmacy 26/51: 4, 21, 0; photo 21/34: 3, 10, 0; planetarium 24/42: 3, 10, 5.
- playground 6/12: 2, 4, 0; podcast 27/35: 4, 4, 0; portfolio 6/22: 16, 0, 0; realestate 6/32: 26, 0, 0; recruitment 30/34: 4, 0, 0; restaurant 33/47: 4, 5, 5; salon 1/18: 14, 3, 0; school 30/39: 4, 0, 5; skiresort 29/45: 4, 12, 0; social 31/34: 3, 0, 0.
- sportsclub 46/69: 5, 13, 5; store 0/36: 10, 26, 0; theatre 32/57: 5, 15, 5; travel 26/39: 4, 9, 0; veterinary 26/41: 4, 11, 0; wedding 21/30: 3, 6, 0; zoo 31/68: 3, 29, 5.
## How is it measured again?
- `php tools/measure_page_cache.php <base URL> …` on running sites: pages kept without cookies, pages from the cache in one visit, and which forms the others carry. It reproduces the figures above, the taking-away aside.
- The sites: one copy of `pinegrap/` with its own `data/` and database a template, served with `tools/sandbox_router.php`; the installer posted with `design_template`, `install_country` and `design_template_starters` (made once in a browser with `StyleDesigner.starterTree()` for every kind on the Design step's cards), then the `install_action=design_template` request with the key from its answer. About four seconds a site; the scripts stand in the text of #21031.
- `PAGE_CACHE_TTL` 3600 in each `data/config.php`; empty `data/cache/page` between two rounds.

## What did keeping pages with a form add?
- Trial of 2026-12-26 on the same 2,197 addresses: 1,155 (53%) before; 1,491 with Add to Cart; 2,103 with the site form and its CAPTCHA; 2,175 with a public event at `?id=`; calendars and the guest comment form add 18 and 4. Measured after the last step (2026-12-27, CAPTCHA on): 2,195; the 2 are forms with a fee.
- A kept page on Store and Market: 2.6 and 2.3 ms with 9 queries, against 34 ms with 101 queries and 19 ms with 65 drawn; 16 visitors at once get about 1,250 pages a second, against 107 and 163. The values' address: 5.6 and 4.7 ms, 15 queries.
