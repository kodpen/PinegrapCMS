---
name: page-cache-overview
description: Start here for the anonymous page cache (PAGE_CACHE_TTL, X-Pinegrap-Cache, data/cache/page): which file answers what - gate, copies, addresses, invalidation, feeds, proxies, starter sites
module: page_cache, page_cache_forms
---

## What is it, in one line?
- A public page drawn the same for everybody is kept as a file and sent by the router without `init.php`; off by default (Features, Page Cache).

## Which file answers which question?
- Why it exists, what is never cached, how to measure: `page-cache-decisions.md`.
- Why a page answers `bypass`, the reasons in their order, the `pg_nc` marker: `page-cache-gate.md`.
- Where the copies lie, their key, lock, stale answer and midnight: `page-file-cache.md`.
- Which address keeps a copy, case and slash: `page-cache-own-address.md`; a record's page and an unsent form's CAPTCHA in the session: `page-cache-record-address.md`.
- A calendar event's page: `page-cache-event-address.md`; a page with a calendar: `page-cache-calendar-page.md`.
- What makes copies old: `page-cache-invalidation.md`; a customer's cart, checkout and purchase: `page-cache-customer-posts.md`; jobs without a signed-in request: `page-cache-background-writers.md`.
- Pages with a form, start at `page-cache-forms.md`: the token fetched later `page-cache-form-values.md`, Add to Cart `page-cache-cart-forms.md`, the site form `page-cache-site-forms.md`, its question `page-cache-form-question.md`, classic pages `page-cache-classic-pages.md`, the cookie notice's answer `page-cache-consent-answer.md`.
- A kept page brought back by Back: `page-cache-back.md`.
- Feeds: `page-cache-feeds.md`. A CDN or proxy in front: `page-cache-proxy-rules.md`.
- What the shipped templates' sites keep, and keeping pages with forms: `page-cache-starter-sites.md`; figures a template: `page-cache-starter-figures.md`.
- The hunt's findings: `page-cache-hunt.md`. A language switch: `language-redirect-choice-cache.md`. Counting a visit answered from a copy: `visitors/page-view-beacon.md`.
