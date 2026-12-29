---
name: site-keeper-news-below
description: Site keeper, new entries of a followed feed that stand below the first 100 a look reads: counted as left unread up to a bound ("more than N"), once, and shown in the duty's row until a run told them
---

## What happens to entries below those a look reads?
- A look reads the first 100 entries of a feed (`WS_KEEPER_FEED_ENTRIES`). Of the 300 below them (`WS_KEEPER_NEWS_BELOW`) the new ones are counted as fallen at once (`ws_keeper_news_below()`); no run is given them.
- New is what is new above: by address and time, not older than the limit of two days; one without a date when its address is unknown.
- Their marks are kept with those of the first 100, 400 together, so none is counted twice. One that waited and slid down there is counted once, as one that left.
- Symptom before (#23374): of 125 entries after an outage of five days 17 were neither waiting nor counted.

## When is "more than" said?
- Where the entry after the last one looked at is new too (`more` of the duty's row). It goes with the count once a run's record names it.

## Who is told?
- The run that reads the source next, in its note and its record ("News left unread"). Until then the duty's row on the keeper's screen says the same words.
- A feed with its oldest entry first shows only old ones among its first 100: no run starts, the row alone tells.

## What is not seen?
- A read ends at 64 KB (`WS_ASSIST_OUTSIDE_READ_MAX`). What a feed holds beyond that is neither read nor counted, also with fewer than 100 entries where they are long.

Tests: `tests/site_keeper_news_below_test.php`.
Related: docs/memory/workspace/site-keeper-news-waiting.md
