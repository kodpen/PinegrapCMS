---
name: article-published-date
description: Which day an article's share card, structured data and sitemap line name (article:published_time, datePublished, dateModified, lastmod): the moment the post went live, by the Fediverse's rule
module: record_live_time
---

## Which day do the share card and the structured data name as published?
- The moment the post went live: when it was sent, or the later moment its record page's one "date at most now" filter first shows it (#19062). Before, always the day it was sent: a post written on the 13th and planned for the 21st looked eight days old to a search engine, while the page, the RSS feed and the Fediverse said the 21st.
- `pg_record_published_at()` reads the date field and asks `pg_ap_record_published()`, the one rule; there is no copy. `activitypub_outbox.php` is loaded on demand, only for a record page with such a filter (about 2 ms and 770 KB without OPcache).
- No such filter, filters on two fields, or a classic form item view page (it has no filters): the day it was sent.
- A date moved to a later day after the post was live is the new published date; until it comes the page answers 404. A date before the day it was sent changes nothing. Times are the site's time zone.

## Which day is the change?
- `article:modified_time` and `dateModified`: the update time its editor gave, else the last save, never before the published time (`pg_record_modified_after()`). A post planned ahead was last saved before it went live.
- `sitemap.xml`: `lastmod` of a designed record page's records is the last save, or the published time when that is later. There is no News sitemap.

## Can a kept page show an old date?
- No page of the post is kept before its date: it answers 404. The dates come from stored values, not from the clock, so a kept page stays right; a save or the job's look at passed dates ([[record-live-time]]) makes it old.

Tests: `tests/article_published_date_test.php`. Related: docs/memory/platform/activitypub-planned-post-date.md, docs/memory/designer/form-feed-item-dates.md, docs/memory/designer/record-update-time-and-video.md
