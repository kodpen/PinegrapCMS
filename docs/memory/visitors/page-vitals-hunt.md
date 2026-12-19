---
name: page-vitals-hunt
description: Bug hunt of real-user page speed (2026-12-19): unseen pages sent figures, a one-view p75, shares rounded onto all or none, a deleted page named as the home page; what read clean
module: page_vitals, visitor_insights
---

## What was fixed?
- A page opened in a background tab and closed unseen, or prerendered by the browser and never opened, sent a beacon with CLS 0 (a prerender also its paint as LCP). It raised the measured views and the good CLS share. `pg_vitals.src.js` now sends figures only for a page the visitor saw (`shown`); the clicks fields still go.
- A page measured once read a p75 spread over its bucket, not its own figure: 2000 ms read 1875, 6000 ms read 6773, INP 120 read 150. `pg_vitals_p75()` gives one sample back as it is.
- Shares rounded to four places read a good share of 1 and a poor share of 0 with one poor view in more than 20,000, so the Speed tile said "100% good". `pg_vitals_share()` keeps a share that is not all under 1 (0.9999) and one that is not none over 0 (0.0001).
- Visitors › Speed listed a slowest page whose row is gone as "Homepage" with a link to the home page: the labeller reads an empty name as the home page. `pg_vitals_pages()` marks such a page `deleted` (`COUNT(p.page_id) = 0`), `pg_visitor_speed_content_rows()` passes it on, and it reads "Deleted page" without a link.

## What read clean?
- `page_view.php`: the vitals part runs after the clicks part, rate limit first, arrays and non-strings refused by `pg_vitals_verify()` and `pg_vitals_parse()`.
- Parse: negative, NaN, strings, arrays, more than six digits and over the limits are refused; the buckets match Google's thresholds on integer figures (the threshold is good).
- Signature by site day, today and yesterday; the page cache keeps a page an hour at most (`PG_PAGE_CACHE_TTL_MAX`), so a cached page stays inside it.
- Upsert, hour and day by the site clock, sweep, trend, page order, the API's params (enum and 1-100 limit checked by the router).
- The script on a browser without PerformanceObserver, `supportedEntryTypes` or `sendBeacon`: it stops before anything; a back-forward cache restore sends nothing more.
- The dashboard perf card's tile (7 days, none without samples).

## What was left?
- A figure over its limit (LCP 60 s, INP 10 s, CLS 10) drops the whole beacon, the other two figures too; documented in `page-vitals-beacon.md`, not changed.
- A beacon is sent once, at the first hiding: a visitor who turns away and comes back loses the later INP. Sending again would count the view twice.
