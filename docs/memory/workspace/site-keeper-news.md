---
name: site-keeper-news
description: Site keeper, the ready duty that follows sources: the look before a run, what counts as new at a page or feed, the marks kept and when they move on, the person's list and picture tick
---

## How does a wake with no news cost nothing?
- `ws_flow_anchor_start()` asks `ws_keeper_news_waits()` (`site_keeper_news.php`) after the allowance. The site itself reads the listed addresses; with nothing new the start is "skipped": no run, no request, no failure, and no silence alert (`site-keeper-wakes.md`).
- Only a start at a time looks. A single wake, an event and a press begin at once. While the run before works, nothing is asked.
- The look stops asking after 20 seconds (`WS_KEEPER_NEWS_TIME`), as it runs in the general job; the addresses left out come first at the next wake.

## What counts as new?
- The first look at an address only keeps what stands there, so a new duty or a new source does not retell old news. The duty's row says so.
- A feed (`site_keeper_feed.php`): an entry whose address and time were not there (its id where it has no address). A corrected title is not new, one published anew is; neither is an entry two days older than the look before.
- A page: a line of text that was not there. Clock times are left out, a line under 40 characters is compared without its figures, one with fewer than 8 letters is passed over.
- Known limit: a page with a long line that differs at every load starts a run at every wake. Its feed is the better source.
- An address that cannot be read is no change. The duty's row names it with the reason; a page only a browser fills is "shows no text without a browser".
- Architect (2026-12-28): the site takes a feed's address and time to tell what is new; its title and short text are a source's words and reach the writing run only through the reading call, never raw.

## What is kept, and where?
- One row of `config_text` a duty, `ws_site_keeper_news_<key>`: times and, for each address, marks of 6 characters, 400 at most. No text of a source. It goes with its duty and with the keeper (`ws_keeper_news_tidy()`); a source taken off the list goes at the next look.
- New marks wait (`wait`) until the run they started ended well (`ws_keeper_news_run()`): done or waiting for a person. A failed or cut run sees the same news again; entries beyond the ten one reading takes (`news_left` of the job's config) come at the next wake.

## Whose list is it?
- The person's: `sources` of the duty's input becomes `web` of the plan (`ws_keeper_news_duty()`); what the assistant answers under `web` is dropped. Without an address the duty cannot be done.
- `pictures`: those of `web` whose pictures may be used, ticked by a person, off at first; a new tick is allowed anew. Asked through `ws_source_picture_may()`: the page read stands under a ticked address, the picture on its host and port (`source-picture.md`).

## Where does the person write the addresses?
- Set-up step "Duties", under the duty's words: `ws_keeper_setup_sources_html()`, a row an address with the tick "Its pictures may be used" (off), ten at most, always one row to write in. "Continue" refuses an empty list and names an address that is none.
- Its text says that an article waits for the person: it changes when a run may publish.

## Why is a feed read without an XML parser?
- A read stops at 64 KB, so a long feed is no whole document: entries are taken one by one and the half one is left out. An entity the feed defines opens nothing.

## What was tried?
- Sandbox, `ws_scheduled_run()` with a stand-in provider and local sources (confirmed 1, 2026-12-28): with nothing new, and with a source slow (12 s, given up after 10), down, moved to another host or a picture, the wake made no run, no request and no model call. A change in both sources made one run; the wake after it none. Not tried: a real provider, a real feed.

Tests: `tests/site_keeper_news_test.php`, `tests/site_keeper_feed_test.php`.
Related: docs/memory/workspace/site-keeper-wakes.md, docs/memory/workspace/workspace-flows-assist-outside.md
