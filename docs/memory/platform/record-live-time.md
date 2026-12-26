---
name: record-live-time
description: A post whose planned minute passes without a save: the general job's look at date fields compared with now, which makes kept pages and sitemap.xml old and sends the Fediverse sweep
module: record_live_time
---

## What was wrong?
- A news post planned for 11:07 was on its own address and in the feed at 11:07, but a list page the page cache kept, and the kept `sitemap.xml`, went on without it: up to twice `PAGE_CACHE_TTL` (30 to 3600 s) and an hour. One that came off by an end date stayed on kept pages as long.

## What does the general job do now?
- Part `record_live` of `job.php`, every tick: `pg_record_live_run()` (`includes/fn/record_live_time.php`, loaded on demand) asks whether a complete record's value of a watched field lies between the last look (`config_text` row `record_live_looked`) and now. If one does, `pg_page_cache_bump()` once, however many passed. Then `pg_ap_heard()` where the Fediverse is set up, so the sweep runs in the same tick, not within 15 minutes.
- The first look, or one after the clock was set back, only remembers the time. After days off, one look covers the whole gap.

## Which fields are watched?
- Date and date-and-time fields a list or record page filters by size (less, at most, greater, at least) against "current date and time" or "current date": designer widgets (`shared_components.system_region_config`) and classic lists (`form_list_view_filters`). A filter with a fixed value reads no clock.
- "Current date" fields are looked at once the date changes, because the filter compares the stored text with `Y-m-d`. The day of the last look is asked for too: a closing date ("is greater than or equal to") takes its record off when that day has ended; before #20220 `sitemap.xml` kept it for up to an hour.
- No such filter on the site: nothing is read from the records and nothing is written.

## What is not covered?
- "days ago" and "current time" filters: those pages wait for the lifetime or midnight (`page-file-cache.md`).
- Site search: a post that went live by time alone is found after the next hourly index run (`designer/design-template-news-publishing.md`).

## Which test guards it?
- `tests/record_live_time_test.php`.

Related: docs/memory/platform/page-cache-invalidation.md, docs/memory/visitors/sitemap-cache.md, docs/memory/designer/page-schedule.md
