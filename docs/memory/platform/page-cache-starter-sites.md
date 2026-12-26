---
name: page-cache-starter-sites
description: Page cache on the shipped starter sites (#19354): how many public pages each template keeps, the forms that keep the others out, proven by taking them away; a look at a calendar and the visit
module: page_cache, widgets
---

## How many pages of a starter site are kept?
- Measured 2026-12-25 (#21031): the 57 templates installed by the real installer, the 2,197 addresses of their sitemaps, signed out, cache on: 1,155 kept (53%). A drawn page 95 ms and 80 queries, a kept one 3 ms and 8 (median of four sites, 14 pages each) (confirmed 1, 2026-12-25).
- None at all: Store, Boutique, Bookshop, Market, Charity, Events. One: Cafe, Salon, Clinic, Law, Launch. Nearly all: Forum, Social, Construction, Campsite, Ferry, Hello.
- The classic sample site has an empty sitemap; 4 of its 85 public pages are kept (a calendar and a form in its shared parts).

## Why are the others drawn each time?
- Proven by taking the parts away one after the other, on the 1,042 pages not kept: without the CAPTCHA none is kept (the token stays); without the site form as well 503; without the Add to Cart forms as well 445; without the guest comment form 4.
- The site form is the newsletter form of the shared footer on Events, Launch, Law, Clinic and others: one form in a shared part keeps every page of the site from being kept. The Speed settings say so in one sentence.
- An Add to Cart button on a card or a product page is a form with a token too: 336 pages carry nothing else.
- The last 90: 72 event pages at `?id=N` (`query`) and 18 calendar pages.
- Figures per template: [[page-cache-starter-figures]].

## Will a page with a form be kept?
- Owner (2026-12-26): "Üç adım da yayından önce". Yes, before the 2026.11.0 release, in three steps, each its own PR, by a plan of its own that the architect reads before the first step: first the Add to Cart form (336 pages carry nothing else), then the site form with its CAPTCHA (with it up to 952 more pages, 96%), then `?id=` of a public event (72). Until then the gate's rule stands: a page with a form is never kept.
- What binds the steps: no token and no CAPTCHA state in a copy. The site's own `no-store` address hands them out, answers only the page's own request and starts the session there. The server's checks do not change.
- Values that cannot be fetched draw the page fresh with what was typed; a press before they arrive waits, then sends. One setting keeps today's gate while the steps land. Each step is measured on the same 2,197 addresses.
- Not taken: a link in the templates' footer in place of the form (new sites only, another look).

## Does looking at a calendar end the cache for the visit?
- Not any more (#21031). `pg_sw_keep_calendar_address()` writes `software.last_calendar_view_url`, which made the session personal: after one look every page of the visit was drawn. 16 templates have a calendar and kept pages: once it was looked at they gave none of their 474 kept pages from the cache, now all (681 to 1,155 over all templates).
- The key is on the session allow-list. The page that writes it (`personal_calendar`) and the event page that prints it as "Back to Calendar" (`personal_calendar_back`, with or without an address in the session) are drawn each time. A new reader of the key must call `pg_page_cache_personal()` too; the test lists the readers.
- The classic calendar page also writes `software.calendar_views`, the visitor's own date and view: that one stays personal.

Tests: `tests/page_cache_calendar_visit_test.php`. Related: docs/memory/platform/page-cache-gate.md, docs/memory/platform/page-cache-decisions.md, docs/memory/platform/page-cache-record-address.md, docs/memory/ui/calendar-back-address.md
