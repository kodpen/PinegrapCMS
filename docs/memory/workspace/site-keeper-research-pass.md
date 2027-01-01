---
name: site-keeper-research-pass
description: The Site keeper's research pass (site_keeper_research.php): two tools, only addresses its own searches found, checked facts with quotes on the sheet, how it ends
---

# The Site keeper's research pass

`includes/workspace/site_keeper_research.php`: `ws_keeper_research_go(&$state, $ways)` does one action (a turn or one
call) over a state kept between steps. Who calls it, the check and the writer: `site-keeper-research-writer.md`.

## What may the pass do?

It has two tools and no other: `search_web` (6 a pass) and `read_web_page` (8 a pass), the read of an address a
search of the same pass found. A redirect is followed only to an address that was found too. Any other tool name is
refused. It has its own tool texts: those of `ai_web_search.php` speak of a person's request and of 8 searches.
Pinegrap AI alone, while web search is offered (`ws_keeper_research_may()`).

## What does the pass see?

The duty's name and words, the sites it reads (`site-keeper-research-own-sources.md`), and the titles written already (at most 50), nothing of a person. The titles rest on
others' words, so they stand in a tool's answer (`ws_keeper_brief_apart()`). A page's text never reaches it: the site
fetches the page, a call without tools turns it into facts, `ws_keeper_source_checked()` checks them, and the tool's
answer is those facts as data. Search extracts do reach it, as data; they are never on the sheet.

## Why is a page of this site no source?

Architect (2026-12-31): a text is not its own proof. The site's own addresses are taken out of a search's results
before the pass sees them, and a read refuses one ("this is a page of this site, not a source"), at every step of a
redirect too. Such a read takes none of the 8 pages and leaves nothing on the sheet. The site's own texts come by
`ws_keeper_site_texts()` (`site-keeper-own-quotes.md`).

- One pure function is asked: `ws_keeper_research_own($url, $hosts)`, over the names of `ws_keeper_research_hosts()`:
  the Hostname, the request's host, and the Hostnames the site had before (`booking_uid_hosts`); each with and
  without `www.`, in letters or in punycode. A language has no domain setting here: it is a path of the same host.
- A subdomain the site does not know counts as outside.

## What stands on the sheet?

Lines of `url`, `time` (the page's day, '' for none), `read` (the day it was read), `fact`, `quote`, `sentence`. No title, no
closing words, no words searched for. `searches` and `pages` stand beside the sheet for the work's list; the
words searched for are the pass's own and must not be handed to a writer.

- `url` is the address that was read, after a redirect the last one. A feed's entry gives its day, never its address:
  it could name a trusted site it is not.
- `time`: a feed entry's own day, else the search's `published`, else the page's `<meta>` `article:published_time` or
  `datePublished`; a day to come is none.
- The sheet keeps to 20,000 characters; each page has an even part of what is left.

## When does a page count as unread?

When the reader fails, answers without the fields or is cut at its length, when the page shows no text, and when a
pattern gives up on the text, a fact or the head the day stands in (`site-keeper-checks-unread-sources.md`). Nothing
of such a page is on the sheet. A page read whole with nothing proved is `read` with 0 facts.

## How does it end?

`ended`: `done`, `limit` (`why`: pages, turns; 16 turns), `stopped` (`why`: `ws_keeper_job_stop()`, `search_off`,
`gone`), `failed` (`why`: `ws_ai_response_problem()`). The sheet holds what was proved until then. `mute` in the state
says why no search was answered, '' once one was.
The stop is asked before each turn and before each page. It does not see that a person stopped the request itself:
that, the request the tokens are counted on and the gateway mark are the caller's.

Tests: `tests/site_keeper_research_test.php`.
Related: docs/memory/workspace/site-keeper-news-read.md, docs/memory/workspace/site-keeper-second-facts.md
