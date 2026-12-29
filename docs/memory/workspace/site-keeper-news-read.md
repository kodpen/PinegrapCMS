---
name: site-keeper-news-read
description: Site keeper, how the duty that follows sources reads one: a call without tools gives fields, the site checks each quote, the run sees the fields alone; ws_keeper_read_apart, no matter told twice
---

## Why are reader and writer apart?
- Architect (2026-12-28): a call without tools turns each source into fixed fields, the site checks that the quote stands in the source, and the run with tools sees only the fields. A trick can falsify a fact, never give an order.
- `site_keeper_news_read.php`. The answer of `read_outside_source` is for this duty the checked fields (`ws_keeper_source_read()`), never the text, a feed's title too. Ten matters at most; how much fits: `site-keeper-news-waiting.md`.

## What does the site check?
- `ws_keeper_source_checked()`: a fact stays only when its quote stands in its part of the source (small letters, one space, one kind of quotation mark), has 8 to 300 characters and holds every figure of the fact. A title with a figure the source lacks is emptied; a time has to stand in the text.
- An entry's address and time are the site's reading of the feed, never the reader's.
- Of a page with new lines only a matter with a quote of such a line goes on, so old news of the same page is not told.
- It does not prove that the fact says what its quote says.

## Which reads count as read apart?
- `ws_keeper_read_apart($job)`: true when the job read a source so, and no MCP server's answer and no web search. Words of the site's visitors (a comment, an order) are not asked there.
- `ws_keeper_duty_reads_apart($duty)` says whether a duty reads so at all: "Follow the news" and "Write a blog post" (architect, 2026-12-28: a run that read the web publishes only when its writer saw checked fields and no page text). Its estimate counts 6,000 tokens more an address. The job's config keeps `read_apart`, `read_whole` (an MCP server's answer) and `read_addresses`, where its facts came from.
- The run keeps the mark of words from outside all the same (`job-outside-words-mark.md`).

## What if the reading call fails?
- Its news waits for the next wake, the other sources' does not. An application agent has no such call.
- Its tokens count on the run's request, so on the keeper's share.

## Which articles of a feed may a run open?
- Architect (2026-12-28), for this duty alone: one the listed feed itself names, by the site's own last reading of it, on the feed's host and port (http listed may be read over https), no climbing path. `ws_keeper_news_named_by($duty, $url)` answers with the feed; its marks (`named`) are renewed at each reading of the feed.
- One an https feed names as http on its own host is told and asked as https (`ws_assist_outside_safer()`, #23374).
- A redirect of it is followed anywhere on that host and port, never down to http; it counts as read under the address the feed names, and where it led gives no right. Other jobs keep "the listed address or under it".
- A feed whose articles all lie on a host that is not listed: the duty's row names that host, to be listed (`away`). An `http` article of a host listed as `https` counts as listed, as the run asks it so.

## How is a matter not told twice?
- A run that wrote of an entry and then failed: the entry's address stands in the article (`ws_keeper_news_told()`), so that entry is seen and the others come again.
- `source: list` gives the run the titles its duty wrote or proposed in seven days ("written"). For a page, whose matters share one address, this and the check for a second article are all that holds.

## What was tried?
- Sandbox, stand-in provider (confirmed 1, 2026-12-28): the reader was sent no tool and the writer no source text; an invented fact was dropped; a matter new in two sources gave one proposal with both addresses under "Sources"; the wake after it made no call. "Write a blog post" with a misled reader and writer: four acts tried, four refused. Not tried: a real provider's quotes.

Tests: `tests/site_keeper_news_read_test.php`, `tests/site_keeper_news_test.php`.
Related: docs/memory/workspace/site-keeper-news.md, docs/memory/workspace/workspace-flows-assist-outside.md
