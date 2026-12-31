---
name: site-keeper-empty-list
description: Site keeper, a feed of which no fact was proved: the run is given the entries' own addresses to read, which addresses, how many, and why they are no source yet
---

## What is a run told of a feed that proved nothing?
- The addresses of the entries this reading took, in the field `addresses`, and a fixed note: nothing in the entries was proved by their own words, a matter is known by reading its address in the same way, and nothing is written that no quote proves (`ws_keeper_source_read()`, `ws_keeper_source_unproved()`).
- Architect (2026-12-31): a list's entry is often a headline alone, so the entry's own page is where the facts are. The demand for a proof and the reader's rules stay as they are, and no word of the source stands in the note.
- Symptom before: the run was told only to write nothing, the entries counted as given all the same, so their pages were never opened and they did not come again.
- A single page that proves nothing gets the old sentence and no address.

## Which addresses, and how many?
- Those of the entries the reader was given: the waiting ones where some wait, ten at most (`WS_KEEPER_SOURCE_ITEMS`). Each as the site read it from the feed, and only one the duty may read (`ws_keeper_news_named_by()`); the feed's own address is left out.
- The last ones fall off until the answer fits the room the source has, and it counts in `source_given`.
- With none left the note is the single page's, so it never promises an address that is not there. "Write a blog post" gets none: it opens no article of a feed.

## May an article name such an address?
- Not before the page itself was read. The answer has no `data`, so `ws_keeper_told_by()` takes no source from it, and `read_addresses` of the job stays as it was.

## What is known not to be done?
- An entry counts as given whether its address was told, fell off or may not be read: it does not come to the next run.
- Where some entries of a feed proved a fact and others did not, the run is told of the first alone.

Tests: `tests/site_keeper_news_read_test.php`.
Related: docs/memory/workspace/site-keeper-news-read.md, docs/memory/workspace/site-keeper-news-waiting.md
